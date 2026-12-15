<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Resources\ServiceVisits;

use App\Actions\Evidence\StoreEvidence;
use App\Enums\EvidenceType;
use App\Enums\ServiceAction;
use App\Enums\ServiceCategory;
use App\Models\ServiceItem;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Support\JobTemplates;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

/**
 * Tashrif formasi bo'laklari (create wizard, edit, tuzatish modali uchun umumiy).
 */
final class VisitForm
{
    public const MAX_EVIDENCE = 10;

    /**
     * @return list<Component>
     */
    public static function details(): array
    {
        return [
            Grid::make(['default' => 1, 'md' => 2])->schema([
                DatePicker::make('visit_date')
                    ->label(__('Tashrif sanasi'))
                    // Telefonda tizim taqvimi (katta, qo'lqop bilan qulay); kompyuterda — Filament JS taqvimi.
                    ->native(static fn (): bool => self::isMobileRequest())
                    ->displayFormat('d.m.Y')
                    ->maxDate(today())
                    ->default(today())
                    ->closeOnDateSelection()
                    ->required(),
                TextInput::make('odometer_km')
                    ->label(__('Probeg'))
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(2_000_000)
                    ->suffix(__('km'))
                    ->inputMode('numeric')
                    ->helperText(__("Spidometrdagi ko'rsatkich. Oldingi tasdiqlangan yozuvdan kam bo'lsa — anomaliya belgisi qo'yiladi."))
                    ->required(),
                Textarea::make('workshop_note')
                    ->label(__('Ustaxona izohi (ixtiyoriy)'))
                    ->rows(3)
                    ->maxLength(5000)
                    ->columnSpanFull(),
            ]),
        ];
    }

    public static function items(): Repeater
    {
        return Repeater::make('items')
            ->label(__('Bajarilgan ishlar'))
            ->schema([
                // «Burilish» (T027): tayyor ish shablonlari — usta yozishni boshlaydi, eng yaqin ishlar chiqadi,
                // tanlasa kategoriya, harakat, tavsif va qism nomi o'zi to'ladi. Bazaga saqlanmaydi.
                Select::make('template')
                    ->label(__('Tayyor ish (tez tanlash)'))
                    ->placeholder(__('Yozing: moy, kolodka, GRM, akkumulyator…'))
                    ->helperText(__('Tanlang — qolgan maydonlar o‘zi to‘ladi. Kerak bo‘lsa o‘zgartiring.'))
                    ->options(static fn (): array => JobTemplates::options())
                    ->searchable()
                    ->getSearchResultsUsing(static fn (string $search): array => JobTemplates::search($search))
                    ->getOptionLabelUsing(static fn (mixed $value): string => JobTemplates::label((string) $value))
                    ->native(false)
                    ->live()
                    ->dehydrated(false)
                    ->afterStateUpdated(static function (mixed $state, Set $set): void {
                        $template = JobTemplates::get((string) $state);

                        if ($template === null) {
                            return;
                        }

                        $set('category', $template['category']);
                        $set('action', $template['action']);
                        $set('description', $template['description']);
                        $set('part_name', $template['part_name']);
                        $set('next_service_km', $template['next_service_km']);
                        $set('next_service_months', $template['next_service_months']);
                    })
                    ->columnSpanFull(),
                Select::make('category')
                    ->label(__('Kategoriya'))
                    ->options(ServiceCategory::options())
                    ->searchable()
                    ->native(false)
                    ->required()
                    ->live(),
                Select::make('action')
                    ->label(__('Harakat'))
                    ->options(ServiceAction::options())
                    ->native(false)
                    ->required(),
                TextInput::make('description')
                    ->label(__('Tavsif'))
                    ->placeholder(__('Masalan: motor moyi va filtri almashtirildi'))
                    ->maxLength(2000)
                    ->required()
                    ->columnSpanFull(),
                TextInput::make('part_name')
                    ->label(__('Qism nomi'))
                    ->maxLength(255),
                TextInput::make('part_number')
                    ->label(__('Qism raqami'))
                    ->maxLength(255)
                    ->extraInputAttributes(['class' => 'font-mono']),
                TextInput::make('quantity')
                    ->label(__('Soni'))
                    ->numeric()
                    ->minValue(0.01)
                    ->maxValue(999_999)
                    ->default(1)
                    ->required(),
                TextInput::make('price')
                    ->label(__('Narx'))
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->suffix(__("so'm"))
                    ->helperText(__("Ixtiyoriy, xaridorga ko'rsatilmaydi")),
                // «Burilish» 3: keyingi xizmat — egaga eslatma boradi, mijoz shu servisga qaytadi.
                TextInput::make('next_service_km')
                    ->label(__('Keyingi xizmat: km dan keyin'))
                    ->numeric()
                    ->integer()
                    ->minValue(100)
                    ->maxValue(300_000)
                    ->suffix(__('km'))
                    ->inputMode('numeric')
                    ->helperText(__('Ixtiyoriy. Egaga eslatma boradi va u sizga qaytadi.')),
                TextInput::make('next_service_months')
                    ->label(__('Keyingi xizmat: oydan keyin'))
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(120)
                    ->suffix(__('oy'))
                    ->inputMode('numeric'),
            ])
            ->columns(['default' => 1, 'md' => 2])
            ->minItems(1)
            ->maxItems(50)
            ->defaultItems(1)
            ->collapsible()
            ->cloneable()
            ->reorderable(false)
            ->itemLabel(static function (array $state): string {
                $category = ServiceCategory::tryFrom((string) ($state['category'] ?? ''));
                $description = trim((string) ($state['description'] ?? ''));

                if ($category === null && $description === '') {
                    return __('Yangi ish');
                }

                return trim(($category?->label() ?? '').($description !== '' ? ' — '.$description : ''));
            })
            ->addActionLabel(__("Yana ish qo'shish"))
            ->validationMessages(['min' => __('Kamida bitta ish kiriting.')]);
    }

    /**
     * @return list<Component>
     */
    public static function evidence(): array
    {
        return [
            FileUpload::make('photos')
                ->label(__('Suratlar'))
                ->helperText(__('JPG, PNG yoki WEBP, har biri ≤ 10 MB. Joylashuv (EXIF) ma\'lumotlari avtomatik o\'chiriladi.'))
                ->image()
                ->multiple()
                ->maxFiles(self::MAX_EVIDENCE)
                ->maxSize(10240)
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                ->storeFiles(false)
                ->panelLayout('grid')
                ->imagePreviewHeight('120'),
            FileUpload::make('receipts')
                ->label(__('Chek va hujjatlar'))
                ->helperText(__('JPG, PNG, WEBP yoki PDF, har biri ≤ 10 MB.'))
                ->multiple()
                ->maxFiles(self::MAX_EVIDENCE)
                ->maxSize(10240)
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                ->storeFiles(false),
        ];
    }

    /**
     * Forma ma'lumotidan Action uchun tashrif massivi.
     *
     * @param  array<string, mixed>  $data
     * @return array{visit_date: mixed, odometer_km: mixed, workshop_note: mixed, items: list<array<string, mixed>>}
     */
    public static function visitPayload(array $data): array
    {
        $items = [];

        foreach ((array) ($data['items'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $items[] = [
                'category' => $item['category'] ?? null,
                'action' => $item['action'] ?? null,
                'description' => $item['description'] ?? null,
                'part_name' => $item['part_name'] ?? null,
                'part_number' => $item['part_number'] ?? null,
                'quantity' => $item['quantity'] ?? 1,
                'price' => $item['price'] ?? null,
                'next_service_km' => $item['next_service_km'] ?? null,
                'next_service_months' => $item['next_service_months'] ?? null,
            ];
        }

        return [
            'visit_date' => $data['visit_date'] ?? null,
            'odometer_km' => $data['odometer_km'] ?? null,
            'workshop_note' => $data['workshop_note'] ?? null,
            'items' => $items,
        ];
    }

    /**
     * Mavjud tashrif ishlarini Repeater holatiga o'giradi.
     *
     * @return list<array<string, mixed>>
     */
    public static function itemsState(ServiceVisit $visit): array
    {
        return $visit->items()->orderBy('id')->get()
            ->map(static fn (ServiceItem $item): array => [
                'category' => $item->category->value,
                'action' => $item->action->value,
                'description' => $item->description,
                'part_name' => $item->part_name,
                'part_number' => $item->part_number,
                'quantity' => (float) $item->quantity,
                'price' => $item->price,
                'next_service_km' => $item->next_service_km,
                'next_service_months' => $item->next_service_months,
            ])
            ->values()
            ->all();
    }

    /**
     * Yuklangan fayllarni StoreEvidence orqali saqlaydi. Faqat vaqtinchalik yuklangan fayllar qabul qilinadi
     * (mijoz yuborgan satr yo'llari e'tiborsiz qoldiriladi).
     *
     * @param  array<string, mixed>  $data
     */
    public static function storeEvidence(User $user, ServiceVisit $visit, array $data): int
    {
        $uploads = [
            EvidenceType::Photo->value => self::files($data['photos'] ?? []),
            EvidenceType::Receipt->value => self::files($data['receipts'] ?? []),
        ];

        $total = count($uploads[EvidenceType::Photo->value]) + count($uploads[EvidenceType::Receipt->value]);

        if ($total === 0) {
            return 0;
        }

        Gate::forUser($user)->authorize('uploadEvidence', $visit);

        $store = app(StoreEvidence::class);

        foreach ($uploads as $type => $files) {
            foreach ($files as $file) {
                $store->handle($user, $visit, $file, EvidenceType::from($type));
            }
        }

        return $total;
    }

    /**
     * @return list<UploadedFile>
     */
    private static function files(mixed $state): array
    {
        if ($state instanceof UploadedFile) {
            return [$state];
        }

        if (! is_array($state)) {
            return [];
        }

        return array_values(array_filter($state, static fn (mixed $f): bool => $f instanceof UploadedFile));
    }

    private static function isMobileRequest(): bool
    {
        return preg_match('/Mobi|Android|iPhone|iPad/i', (string) request()->userAgent()) === 1;
    }
}
