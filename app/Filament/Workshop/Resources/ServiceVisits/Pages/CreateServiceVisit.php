<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Resources\ServiceVisits\Pages;

use App\Actions\Services\CreateVisit;
use App\Exceptions\DomainException;
use App\Filament\Workshop\Resources\ServiceVisits\ServiceVisitResource;
use App\Filament\Workshop\Resources\ServiceVisits\VisitForm;
use App\Filament\Workshop\Support\AllowedVehicles;
use App\Filament\Workshop\Support\DomainGuard;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Support\PlateMasker;
use App\Support\VinValidator;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\CreateRecord\Concerns\HasWizard;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

/**
 * Tashrif yaratish wizard'i: mashina → ishlar → dalillar.
 * Mashina faqat ustaxonaga ruxsat etilganlardan yoki FindVehicle sahifasidan (?vehicle=public_id) tanlanadi.
 */
final class CreateServiceVisit extends CreateRecord
{
    use HasWizard;

    protected static string $resource = ServiceVisitResource::class;

    #[Locked]
    public ?string $preselectedVehicle = null;

    public function getTitle(): string
    {
        return __('Yangi tashrif');
    }

    public function mount(): void
    {
        $publicId = request()->query('vehicle');

        if (is_string($publicId) && $publicId !== '') {
            $vehicle = Vehicle::query()->where('public_id', $publicId)->first();

            if ($vehicle !== null && Gate::allows('viewBasic', $vehicle)) {
                $this->preselectedVehicle = $vehicle->public_id;
            }
        }

        parent::mount();
    }

    protected function authorizeAccess(): void
    {
        abort_unless(ServiceVisitResource::canCreate(), 403);
    }

    /**
     * @return array<Step>
     */
    protected function getSteps(): array
    {
        // "1/3 · …" — telefonda wizard sarlavhasida faqat joriy qadam ko'rinadi, nechanchi qadam ekani shu yerdan bilinadi.
        return [
            Step::make(__('Mashina'))
                ->description('1/3 · '.__('Qaysi mashina'))
                ->icon('heroicon-o-truck')
                ->schema([
                    Select::make('vehicle')
                        ->label(__('Mashina'))
                        ->placeholder(__('VIN yoki davlat raqami bo\'yicha qidiring'))
                        ->searchable()
                        ->native(false)
                        ->required()
                        ->default(fn (): ?string => $this->preselectedVehicle)
                        ->getSearchResultsUsing(fn (string $search): array => $this->searchVehicles($search))
                        ->getOptionLabelUsing(fn (?string $value): ?string => $this->vehicleLabel($value))
                        ->options(fn (): array => $this->recentVehicles())
                        ->helperText(__("Ro'yxatda yo'q bo'lsa — \"Mashinani topish\" sahifasidan qidiring yoki yangi pasport yarating.")),
                    Text::make(__("Mashina tarixini ko'rish uchun egasidan ruxsat kodi oling (\"Ruxsat kodi\" sahifasi)."))
                        ->color('gray'),
                    ...VisitForm::details(),
                ]),
            Step::make(__('Ishlar'))
                ->description('2/3 · '.__('Nima qilindi'))
                ->icon('heroicon-o-wrench')
                ->schema([
                    VisitForm::items(),
                ]),
            Step::make(__('Dalillar'))
                ->description('3/3 · '.__('Surat va cheklar'))
                ->icon('heroicon-o-camera')
                ->schema(VisitForm::evidence()),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = Auth::user();
        /** @var Workshop $workshop */
        $workshop = Filament::getTenant();

        Gate::authorize('create', [ServiceVisit::class, $workshop]);

        return DomainGuard::run(function () use ($user, $workshop, $data): ServiceVisit {
            $vehicle = $this->resolveVehicle((string) ($data['vehicle'] ?? ''), $workshop);

            return DB::transaction(static function () use ($user, $workshop, $vehicle, $data): ServiceVisit {
                $visit = app(CreateVisit::class)->handle($user, $workshop, $vehicle, VisitForm::visitPayload($data));

                VisitForm::storeEvidence($user, $visit, $data);

                return $visit;
            });
        });
    }

    protected function getCreatedNotificationTitle(): string
    {
        return __('Qoralama saqlandi — tekshirib, tasdiqqa yuboring');
    }

    protected function getRedirectUrl(): string
    {
        return ServiceVisitResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    public function canCreateAnother(): bool
    {
        return false;
    }

    private function resolveVehicle(string $publicId, Workshop $workshop): Vehicle
    {
        $allowed = $publicId !== '' && (
            $publicId === $this->preselectedVehicle
            || AllowedVehicles::query($workshop)->where('public_id', $publicId)->exists()
        );

        $vehicle = $allowed ? Vehicle::query()->where('public_id', $publicId)->first() : null;

        if ($vehicle === null || Gate::denies('viewBasic', $vehicle)) {
            throw new DomainException(__("Mashina topilmadi yoki unga tashrif ochishga ruxsat yo'q."));
        }

        return $vehicle;
    }

    /**
     * @return array<string, string>
     */
    private function searchVehicles(string $search): array
    {
        /** @var Workshop $workshop */
        $workshop = Filament::getTenant();

        $vin = VinValidator::normalize($search);
        $plate = PlateMasker::normalize($search);

        if (mb_strlen($vin) < 2) {
            return [];
        }

        return AllowedVehicles::query($workshop)
            ->where(static function (Builder $q) use ($vin, $plate): void {
                $q->where('vin', 'like', '%'.$vin.'%');

                if ($plate !== '') {
                    $q->orWhereHas('plates', static fn (Builder $p) => $p->where('plate', 'like', '%'.$plate.'%'));
                }
            })
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->mapWithKeys(static fn (Vehicle $v): array => [$v->public_id => AllowedVehicles::label($v)])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function recentVehicles(): array
    {
        /** @var Workshop $workshop */
        $workshop = Filament::getTenant();

        $options = AllowedVehicles::query($workshop)
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->mapWithKeys(static fn (Vehicle $v): array => [$v->public_id => AllowedVehicles::label($v)])
            ->all();

        if ($this->preselectedVehicle !== null && ! isset($options[$this->preselectedVehicle])) {
            $label = $this->vehicleLabel($this->preselectedVehicle);

            if ($label !== null) {
                $options = [$this->preselectedVehicle => $label] + $options;
            }
        }

        return $options;
    }

    private function vehicleLabel(?string $publicId): ?string
    {
        if ($publicId === null || $publicId === '') {
            return null;
        }

        $vehicle = Vehicle::query()->where('public_id', $publicId)->first();

        return $vehicle !== null ? AllowedVehicles::label($vehicle) : null;
    }
}
