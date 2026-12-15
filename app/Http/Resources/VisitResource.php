<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\VisitStatus;
use App\Enums\WorkshopStatus;
use App\Models\Dispute;
use App\Models\ServiceEvidence;
use App\Models\ServiceItem;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Workshop;
use App\Support\PhoneNormalizer;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;

/**
 * Visit DTO (ARCHITECTURE §9). Ikki variant:
 *  - owner:  to'liq (narx, izohlar, nizo matni; owner_note faqat joriy egalik davridagi tashriflar uchun);
 *  - public: xaridor uchun (TZ §4) — usta ismi qisqartirilgan, narx/izoh/nizo matni yo'q,
 *            dalil havolalari vaqtinchalik imzolangan URL.
 *
 * Chaqiruvchi RELATIONS ni eager-load qilsin (strict mode).
 *
 * @property ServiceVisit $resource
 */
final class VisitResource extends JsonResource
{
    public const VARIANT_OWNER = 'owner';

    public const VARIANT_PUBLIC = 'public';

    /** Xaridor sahifasidagi dalil havolalarining amal qilish muddati (daqiqa). */
    public const PUBLIC_EVIDENCE_TTL_MINUTES = 10; // FR-5.8

    /** @var list<string> */
    public const RELATIONS = [
        'workshop',
        'creator',
        'confirmer',
        'items',
        'evidence',
        'disputes',
        'correction',
        'amends',
    ];

    private string $variant = self::VARIANT_OWNER;

    private ?CarbonInterface $ownerNotesSince = null;

    public function variant(string $variant): self
    {
        if (! in_array($variant, [self::VARIANT_OWNER, self::VARIANT_PUBLIC], true)) {
            throw new InvalidArgumentException("Noma'lum variant: {$variant}");
        }

        $this->variant = $variant;

        return $this;
    }

    /**
     * owner_note faqat shu sanadan keyin yaratilgan tashriflar uchun ko'rsatiladi (FR-3.6:
     * yangi ega oldingi egalarning izohlarini ko'rmaydi). null — owner_note umuman chiqmaydi.
     */
    public function withOwnerNotesSince(?CarbonInterface $since): self
    {
        $this->ownerNotesSince = $since;

        return $this;
    }

    /**
     * @param  iterable<ServiceVisit>  $visits
     * @return list<array<string, mixed>>
     */
    public static function listFor(iterable $visits, string $variant, ?Request $request = null, ?CarbonInterface $ownerNotesSince = null): array
    {
        $request ??= request();
        $out = [];

        foreach ($visits as $visit) {
            $out[] = (new self($visit))
                ->variant($variant)
                ->withOwnerNotesSince($ownerNotesSince)
                ->resolve($request);
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $visit = $this->resource;
        $public = $this->variant === self::VARIANT_PUBLIC;

        /** @var Workshop|null $workshop */
        $workshop = $this->relation($visit, 'workshop');
        /** @var User|null $creator */
        $creator = $this->relation($visit, 'creator');
        /** @var User|null $confirmer */
        $confirmer = $this->relation($visit, 'confirmer');
        /** @var Collection<int, ServiceItem> $items */
        $items = $this->relation($visit, 'items');
        /** @var Collection<int, ServiceEvidence> $evidence */
        $evidence = $this->relation($visit, 'evidence');
        /** @var Collection<int, Dispute> $disputes */
        $disputes = $this->relation($visit, 'disputes');
        /** @var ServiceVisit|null $correction */
        $correction = $this->relation($visit, 'correction');
        /** @var ServiceVisit|null $amends */
        $amends = $this->relation($visit, 'amends');

        $trust = $visit->trust();

        $data = [
            'public_id' => $visit->public_id,
            'visit_date' => $visit->visit_date?->toDateString(),
            'odometer_km' => $visit->odometer_km,
            'status' => $visit->status->value,
            'status_label' => $visit->status->label(),
            'workshop' => [
                'name' => $workshop?->name,
                'city' => $workshop?->city,
                'verified' => $workshop?->status === WorkshopStatus::Verified,
                'blocked' => $workshop?->status === WorkshopStatus::Blocked,
                ...$this->workshopContact($workshop, $request),
            ],
            'mechanic_name' => $this->personName($creator?->name, $public),
            'confirmed_by_name' => $this->personName($confirmer?->name, $public),
            'items' => $items->map(fn (ServiceItem $item): array => $this->item($item, $public))->values()->all(),
            'evidence' => $evidence->map(fn (ServiceEvidence $e): array => $this->evidence($e, $public))->values()->all(),
            'trust' => [
                ...$trust->toArray(),
                'level_label' => $trust->level->label(),
            ],
            'owner_ack' => $visit->owner_ack_at !== null,
            'disputed' => $disputes->isNotEmpty(),
            'odometer_anomaly' => (bool) $visit->odometer_anomaly,
            'entered_late' => (bool) $visit->entered_late,
            'is_correction' => $visit->amends_visit_id !== null,
            'amends' => $amends?->public_id,
            'corrected_by' => $correction?->public_id,
            'entered_at' => ($visit->submitted_at ?? $visit->created_at)?->toIso8601String(),
            'confirmed_at' => $visit->confirmed_at?->toIso8601String(),
        ];

        if ($public) {
            return $data;
        }

        $latestDispute = $disputes->sortByDesc('id')->first();

        $showOwnerNote = $this->ownerNotesSince !== null
            && $visit->created_at !== null
            && $visit->created_at->greaterThanOrEqualTo($this->ownerNotesSince);

        // FR-3.6: nizo matnini (egasining erkin matni — owner_note kabi) oldingi egasi yozgan bo'lsa, yangi ega ko'rmaydi.
        // Holat, ustaxona javobi va moderator qarori ko'rinadi; moderator esa hammasini ko'radi (TZ §4).
        $viewer = $request->user();
        $showDisputeReason = $latestDispute instanceof Dispute && $viewer instanceof User
            && ((int) $latestDispute->opened_by_user_id === (int) $viewer->getKey() || $viewer->isModerator());

        return [
            ...$data,
            'workshop_note' => $visit->workshop_note,
            'owner_note' => $showOwnerNote ? $visit->owner_note : null,
            'owner_ack_at' => $visit->owner_ack_at?->toIso8601String(),
            // Tugma faqat server ruxsat bersa (oldingi egasi davridagi yozuvni yangi ega tasdiqlay olmaydi).
            'can_acknowledge' => $viewer instanceof User && $viewer->can('acknowledge', $visit),
            'self_confirmed' => (bool) $visit->self_confirmed,
            'total_price' => $items->contains(static fn (ServiceItem $i): bool => $i->price !== null)
                ? (int) $items->sum(static fn (ServiceItem $i): int => self::lineTotal($i) ?? 0)
                : null,
            'dispute' => $latestDispute instanceof Dispute ? [
                'public_id' => $latestDispute->public_id,
                'status' => $latestDispute->status->value,
                'status_label' => $latestDispute->status->label(),
                'is_open' => $latestDispute->isOpen(),
                'reason' => $showDisputeReason ? $latestDispute->reason : null,
                'opened_by_previous_owner' => ! $showDisputeReason,
                'workshop_response' => $latestDispute->workshop_response,
                'resolution_note' => $latestDispute->resolution_note,
                'created_at' => $latestDispute->created_at?->toIso8601String(),
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function item(ServiceItem $item, bool $public): array
    {
        $data = [
            'category' => $item->category->value,
            'category_label' => $item->category->label(),
            'action' => $item->action->value,
            'action_label' => $item->action->label(),
            'description' => $item->description,
            'part_name' => $item->part_name,
        ];

        if ($public) {
            return $data;
        }

        return [
            ...$data,
            'part_number' => $item->part_number,
            'quantity' => (float) $item->quantity,
            // `price` — birlik narxi (eski kalit, moslik uchun); satr summasi = soni × birlik narxi ("Jami" shulardan yig'iladi).
            'price' => $item->price,
            'unit_price' => $item->price,
            'line_total' => self::lineTotal($item),
        ];
    }

    /**
     * Satr summasi: soni × birlik narxi (narx kiritilmagan bo'lsa null).
     */
    public static function lineTotal(ServiceItem $item): ?int
    {
        return $item->price === null ? null : (int) round((float) $item->quantity * (int) $item->price);
    }

    /**
     * @return array<string, mixed>
     */
    private function evidence(ServiceEvidence $evidence, bool $public): array
    {
        $url = null;

        if (Route::has('evidence.show')) {
            $params = ['evidence' => $evidence->public_id];
            $url = $public
                ? URL::temporarySignedRoute('evidence.show', now()->addMinutes(self::PUBLIC_EVIDENCE_TTL_MINUTES), $params)
                : route('evidence.show', $params);
        }

        $data = [
            'public_id' => $evidence->public_id,
            'type' => $evidence->type->value,
            'type_label' => $evidence->type->label(),
            'is_image' => $evidence->isImage(),
            'url' => $url,
        ];

        if ($public) {
            return $data;
        }

        return [
            ...$data,
            'original_name' => $evidence->original_name,
            'size' => $evidence->size,
        ];
    }

    /**
     * Xaridor uchun: "Aziz Karimov" -> "Aziz K." (TZ §4).
     */
    private function personName(?string $name, bool $public): ?string
    {
        if ($name === null || trim($name) === '') {
            return null;
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        if (! $public) {
            return $name;
        }

        $parts = explode(' ', $name);
        $first = array_shift($parts);
        $last = array_pop($parts);

        if ($last === null || $last === '') {
            return $first;
        }

        return $first.' '.mb_strtoupper(mb_substr($last, 0, 1)).'.';
    }

    /**
     * Eager-load qilingan bo'lsa shuni oladi, aks holda to'g'ridan-to'g'ri so'rov
     * (strict mode'dagi lazy-loading xatosini chetlab o'tadi).
     */
    private function relation(Model $model, string $name): mixed
    {
        if ($model->relationLoaded($name)) {
            return $model->getRelation($name);
        }

        $results = $model->{$name}()->getResults();
        $model->setRelation($name, $results);

        return $results;
    }

    /**
     * «Burilish» (T027): har bir yozuv — ustaxona vitrinasi. Xaridor/ega servis bilan bog'lana oladi,
     * bosilishlar ustaxona panelida «saytdan kelgan mijozlar» sifatida sanaladi.
     * Bloklangan ustaxona kontakti ko'rsatilmaydi.
     *
     * @return array<string, mixed>
     */
    private function workshopContact(?Workshop $workshop, Request $request): array
    {
        if ($workshop === null || $workshop->status === WorkshopStatus::Blocked) {
            return ['slug' => null, 'address' => null, 'phone' => null, 'phone_display' => null, 'map_url' => null, 'confirmed_visits' => 0, 'contact_url' => null];
        }

        // Bir so'rov ichida (bir ustaxonaning ko'p tashrifi) qayta hisoblamaslik uchun — request atributida.
        $key = 'workshop_confirmed_visits.'.$workshop->getKey();
        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, ServiceVisit::query()
                ->where('workshop_id', $workshop->getKey())
                ->where('status', VisitStatus::Confirmed->value)
                ->count());
        }

        $mapUrl = null;
        if ($workshop->lat !== null && $workshop->lng !== null) {
            $mapUrl = 'https://yandex.uz/maps/?pt='.$workshop->lng.','.$workshop->lat.'&z=17&l=map';
        } elseif (filled($workshop->address)) {
            $mapUrl = 'https://yandex.uz/maps/?text='.rawurlencode(trim($workshop->name.', '.$workshop->address.', '.$workshop->city, ' ,'));
        }

        $phone = filled($workshop->phone) ? (string) $workshop->phone : null;

        return [
            'slug' => $workshop->slug,
            'address' => $workshop->address,
            'phone' => $phone,
            'phone_display' => $phone !== null ? PhoneNormalizer::display($phone) : null,
            'map_url' => $mapUrl,
            'confirmed_visits' => (int) $request->attributes->get($key),
            'contact_url' => route('workshop.contact', ['workshop' => $workshop->slug]),
        ];
    }
}
