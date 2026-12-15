<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Ownership\UploadOwnershipDocument;
use App\Actions\Vehicles\ChangePlate;
use App\Actions\Vehicles\ClaimVehicle;
use App\Actions\Vehicles\FindVehicle;
use App\Actions\Vehicles\RegisterVehicle;
use App\Actions\Vehicles\RemoveVehiclePhoto;
use App\Actions\Vehicles\UpdateVehiclePhoto;
use App\Enums\TransferStatus;
use App\Enums\VisitStatus;
use App\Exceptions\DomainException;
use App\Http\Requests\ChangePlateRequest;
use App\Http\Requests\StoreVehicleRequest;
use App\Http\Resources\VisitResource;
use App\Models\Ownership;
use App\Models\OwnershipTransfer;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePlate;
use App\Support\PlateNormalizer;
use App\Support\SupportContact;
use App\Support\UpcomingServices;
use App\Support\VehiclePhoto;
use App\Support\VinValidator;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class VehicleController extends Controller
{
    public function create(Request $request): Response
    {
        Gate::authorize('create', Vehicle::class);

        return Inertia::render('Garage/VehicleCreate', [
            'maxYear' => (int) now()->year + 1,
            // Band VIN holati (store'dan qaytganda): unclaimed → claim taklifi, taken → band.
            'conflict' => $request->session()->get('vin_conflict'),
        ]);
    }

    public function store(StoreVehicleRequest $request, FindVehicle $find, RegisterVehicle $register): RedirectResponse
    {
        Gate::authorize('create', Vehicle::class);

        /** @var User $user */
        $user = $request->user();
        /** @var array{vin: string, brand: string, model: string, year: int|string, color: string, engine?: string|null, plate?: string|null} $data */
        $data = $request->validated();

        // FR-2.2: band VIN — xabar va (unclaimed bo'lsa) biriktirish taklifi.
        $existing = $find->handle($data['vin']);

        if ($existing !== null && $existing->vin === $data['vin']) {
            $conflict = $existing->isUnclaimed()
                ? [
                    'type' => 'unclaimed',
                    'vin' => $existing->vin,
                    'vehicle' => [
                        'public_id' => $existing->public_id,
                        'vin' => $existing->vin,
                        'brand' => $existing->brand,
                        'model' => $existing->model,
                        'year' => $existing->year,
                        'color' => $existing->color,
                    ],
                ]
                : ['type' => 'taken', 'vin' => $existing->vin, 'vehicle' => null, 'message' => SupportContact::vinTakenMessage()];

            return back()
                ->withInput()
                ->with('vin_conflict', $conflict)
                ->with('error', $existing->isUnclaimed()
                    ? __("Bu mashinaning tarixi bor, o'zingizga biriktirasizmi?")
                    // Batafsil yo'l-yo'riq kartada — toast faqat qisqa sarlavha (bir matn ikki marta chiqmasin).
                    : __('Bu VIN band.'));
        }

        // Band raqam — xato toast'da emas, maydon ostida (RegisterVehicle baribir tranzaksiya ichida qayta tekshiradi).
        $plate = (string) ($data['plate'] ?? '');

        if ($plate !== '' && PlateNormalizer::isTakenByAnother($plate)) {
            throw ValidationException::withMessages(['plate' => PlateNormalizer::takenMessage()]);
        }

        $vehicle = $register->handle($user, $data);

        $message = __("Mashina garajingizga qo'shildi.");
        if (VinValidator::checkDigitWarning($vehicle->vin)) {
            $message .= ' '.__('Diqqat: VIN nazorat belgisi mos kelmadi — texpasportdagi VIN bilan solishtirib chiqing.');
        }

        return redirect()->route('vehicles.show', $vehicle)->with('success', $message);
    }

    public function claim(Request $request, Vehicle $vehicle, ClaimVehicle $claim): RedirectResponse
    {
        Gate::authorize('claim', $vehicle);

        /** @var User $user */
        $user = $request->user();
        $claim->handle($user, $vehicle);

        return redirect()->route('vehicles.show', $vehicle)
            ->with('success', __("Mashina sizga biriktirildi. Egalik moderator tomonidan tekshiriladi, tarix esa hozirdan ko'rinadi."));
    }

    public function show(Request $request, Vehicle $vehicle): Response
    {
        Gate::authorize('viewHistory', $vehicle);

        /** @var User $user */
        $user = $request->user();
        $canManage = $user->can('manage', $vehicle);

        /** @var Ownership|null $ownership */
        $ownership = $vehicle->currentOwnership()->first();
        $isOwner = $ownership !== null && (int) $ownership->user_id === (int) $user->getKey();

        // TZ §4 maxfiylik matritsasi: bu sahifa egasi varianti (narxlar, izohlar, nizo matni,
        // egalar soni). Grant'li usta yoki boshqa ustaxona tarixni faqat Filament panelida ko'radi.
        abort_unless($isOwner || $user->isModerator(), 403);

        /** @var VehiclePlate|null $plate */
        $plate = $vehicle->currentPlate();

        $plates = $vehicle->plates()
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->get()
            ->map(static fn (VehiclePlate $p): array => [
                'plate' => $p->plate,
                'valid_from' => self::date($p->getAttribute('valid_from')),
                'valid_to' => self::date($p->getAttribute('valid_to')),
            ])
            ->values()
            ->all();

        $recorded = [VisitStatus::Confirmed->value, VisitStatus::Disputed->value];
        $stats = $vehicle->visits()
            ->whereIn('status', $recorded)
            ->selectRaw('count(*) as visits_count, sum(case when odometer_anomaly then 1 else 0 end) as anomalies')
            ->toBase()
            ->first();
        // "Oxirgi probeg" — eng so'nggi tashrifdagi ko'rsatkich (xaridor hisoboti bilan bir xil), maksimum emas:
        // probeg orqaga ketgan bo'lsa egasi buni darhol ko'rishi kerak.
        if ($stats !== null) {
            $stats->last_km = $vehicle->visits()->whereIn('status', $recorded)
                ->orderByDesc('visit_date')->orderByDesc('id')->value('odometer_km');
        }

        $startedAt = $isOwner ? $ownership->getAttribute('started_at') : null;
        $ownerNotesSince = $startedAt instanceof CarbonInterface ? $startedAt : null;

        return Inertia::render('Garage/VehicleShow', [
            'vehicle' => [
                'public_id' => $vehicle->public_id,
                'vin' => $vehicle->vin,
                'brand' => $vehicle->brand,
                'model' => $vehicle->model,
                'year' => $vehicle->year,
                'color' => $vehicle->color,
                'engine' => $vehicle->engine,
                'status' => $vehicle->status->value,
                'status_label' => $vehicle->status->label(),
                'plate' => $plate?->plate,
                'plates' => $plates,
                'owners_count' => $vehicle->ownersCount(),
                'ownership_status' => $isOwner ? $ownership->status->value : null,
                'ownership_status_label' => $isOwner ? $ownership->status->label() : null,
                'qr_url' => route('vehicle.qr', $vehicle),
                // Mashina rasmi: imzolangan URL'lar (vehicles.photo.show) yoki null.
                'photo' => VehiclePhoto::urls($vehicle),
                // Egalik holati va texpasport (FR-3.3). Faqat egasiga; moderator uchun null.
                'ownership' => $isOwner ? [
                    'status' => $ownership->status->value,
                    'status_label' => $ownership->status->label(),
                    'has_document' => filled($ownership->verification_doc_path),
                    'rejection_reason' => $ownership->rejection_reason,
                ] : null,
            ],
            'stats' => [
                'visits_count' => (int) ($stats->visits_count ?? 0),
                'last_km' => isset($stats->last_km) ? (int) $stats->last_km : null,
                'anomalies' => (int) ($stats->anomalies ?? 0),
                'owners_count' => $vehicle->ownersCount(),
            ],
            'can' => [
                'manage' => $canManage,
                'acknowledge' => $isOwner,
            ],
            // «Burilish» 3: keyingi xizmatlar — qaysi servisda qilingani va qo'ng'iroq tugmasi bilan.
            'upcoming' => $isOwner ? UpcomingServices::forVehicle($vehicle) : [],
            'visits' => Inertia::defer(fn (): array => VisitResource::listFor(
                $this->historyQuery($vehicle)->orderByDesc('visit_date')->orderByDesc('id')->get(),
                VisitResource::VARIANT_OWNER,
                $request,
                $ownerNotesSince,
            )),
            'odometer' => Inertia::defer(fn (): array => $vehicle->visits()
                ->whereIn('status', $recorded)
                ->orderBy('visit_date')
                ->orderBy('id')
                ->get(['visit_date', 'odometer_km', 'odometer_anomaly'])
                ->map(static fn (ServiceVisit $v): array => [
                    'date' => $v->visit_date?->toDateString(),
                    'km' => (int) $v->odometer_km,
                    'anomaly' => (bool) $v->odometer_anomaly,
                ])
                ->values()
                ->all()),
            'shares' => $canManage ? ShareController::activeLinks($vehicle) : [],
            'outgoingTransfer' => $canManage ? $this->outgoingTransfer($vehicle) : null,
        ]);
    }

    public function plate(ChangePlateRequest $request, Vehicle $vehicle, ChangePlate $changePlate): RedirectResponse
    {
        Gate::authorize('manage', $vehicle);

        /** @var User $user */
        $user = $request->user();

        try {
            $changePlate->handle($user, $vehicle, (string) $request->validated('plate'));
        } catch (DomainException $e) {
            // Band yoki bir xil raqam — varaq ochiq qoladi, xato maydon ostida ko'rinadi.
            throw ValidationException::withMessages(['plate' => $e->getMessage()]);
        }

        return back()->with('success', __('Davlat raqami yangilandi. Eski raqam tarixda saqlanadi.'));
    }

    /**
     * Texpasport suratini yuklash (FR-3.3). Maydon: `document` (jpg/png/webp/pdf, ≤ 10 MB).
     */
    public function ownershipDocument(Request $request, Vehicle $vehicle, UploadOwnershipDocument $upload): RedirectResponse
    {
        Gate::authorize('manage', $vehicle);

        $request->validate([
            'document' => ['required', 'file', 'max:10240'],
        ], [
            'document.required' => __('Texpasport suratini tanlang.'),
            'document.file' => __('Fayl yuklanmadi, qaytadan urinib ko\'ring.'),
            'document.uploaded' => __('Fayl yuklanmadi. Hajmi 10 MB dan oshmasin.'),
            'document.max' => __('Fayl hajmi 10 MB dan oshmasin.'),
        ]);

        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('document');

        /** @var Ownership|null $ownership */
        $ownership = $vehicle->currentOwnership()->where('user_id', $user->getKey())->first();

        if ($ownership === null) {
            throw new DomainException(__('Faqat mashinaning joriy egasi hujjat yuklay oladi.'));
        }

        $replaced = filled($ownership->verification_doc_path);
        $upload->handle($user, $ownership, $file);

        return back()->with('success', $replaced
            ? __('Texpasport surati yangilandi. Moderator tekshirgach egalik tasdiqlanadi.')
            : __('Texpasport surati yuklandi. Moderator tekshirgach egalik tasdiqlanadi.'));
    }

    /**
     * Mashina rasmini qo'yish/almashtirish. Maydon: `photo` (jpg/png/webp, ≤ 10 MB). Xato — maydon ostida.
     */
    public function photo(Request $request, Vehicle $vehicle, UpdateVehiclePhoto $update): RedirectResponse
    {
        Gate::authorize('manage', $vehicle);

        $request->validate([
            'photo' => ['required', 'file', 'max:10240'],
        ], [
            'photo.required' => __('Rasmni tanlang.'),
            'photo.file' => __('Fayl yuklanmadi, qaytadan urinib ko\'ring.'),
            'photo.uploaded' => __('Fayl yuklanmadi. Hajmi 10 MB dan oshmasin.'),
            'photo.max' => __('Fayl hajmi 10 MB dan oshmasin.'),
        ]);

        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('photo');
        $replaced = filled($vehicle->photo_path);

        try {
            $update->handle($user, $vehicle, $file);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['photo' => $e->getMessage()]);
        }

        return back()->with('success', $replaced ? __('Mashina rasmi almashtirildi.') : __('Mashina rasmi qo‘shildi.'));
    }

    public function removePhoto(Request $request, Vehicle $vehicle, RemoveVehiclePhoto $remove): RedirectResponse
    {
        Gate::authorize('manage', $vehicle);

        /** @var User $user */
        $user = $request->user();

        try {
            $remove->handle($user, $vehicle);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['photo' => $e->getMessage()]);
        }

        return back()->with('success', __('Mashina rasmi o‘chirildi.'));
    }

    private static function date(mixed $value): ?string
    {
        return $value instanceof CarbonInterface ? $value->toDateString() : null;
    }

    /**
     * Egasi uchun tarix: qoralamalardan tashqari barcha tashriflar.
     *
     * @return HasMany<ServiceVisit, Vehicle>
     */
    private function historyQuery(Vehicle $vehicle): HasMany
    {
        return $vehicle->visits()
            ->where('status', '!=', VisitStatus::Draft->value)
            ->with(VisitResource::RELATIONS);
    }

    /**
     * `recipient_linked` false — qabul qiluvchi taklif paytida ro'yxatdan o'tmagan edi: u ro'yxatdan o'tgach
     * egasi "Taklifni yangilash" (shu telefon bilan POST transfers.store) qilishi kerak.
     *
     * @return array{public_id: string, to_phone: string, expires_at: string|null, recipient_linked: bool, recipient_registered: bool}|null
     */
    private function outgoingTransfer(Vehicle $vehicle): ?array
    {
        /** @var OwnershipTransfer|null $transfer */
        $transfer = OwnershipTransfer::query()
            ->where('vehicle_id', $vehicle->getKey())
            ->where('status', TransferStatus::Initiated->value)
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if ($transfer === null) {
            return null;
        }

        return [
            'public_id' => $transfer->public_id,
            'to_phone' => $transfer->to_phone,
            'expires_at' => $transfer->expires_at?->toIso8601String(),
            'recipient_linked' => $transfer->getAttribute('to_user_id') !== null,
            'recipient_registered' => $transfer->getAttribute('to_user_id') !== null
                || User::query()->where('phone', $transfer->to_phone)->exists(),
        ];
    }
}
