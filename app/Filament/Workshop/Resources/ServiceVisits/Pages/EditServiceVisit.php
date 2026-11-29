<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Resources\ServiceVisits\Pages;

use App\Actions\Services\UpdateDraftVisit;
use App\Filament\Workshop\Resources\ServiceVisits\ServiceVisitResource;
use App\Filament\Workshop\Resources\ServiceVisits\VisitActions;
use App\Filament\Workshop\Resources\ServiceVisits\VisitForm;
use App\Filament\Workshop\Support\DomainGuard;
use App\Models\ServiceVisit;
use App\Models\User;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Faqat qoralama tahrirlanadi (ServiceVisitPolicy::update) — UpdateDraftVisit orqali.
 */
final class EditServiceVisit extends EditRecord
{
    protected static string $resource = ServiceVisitResource::class;

    public function getTitle(): string
    {
        return __('Qoralamani tahrirlash');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Mashina'))
                ->icon('heroicon-o-truck')
                ->compact()
                ->schema([
                    Text::make(static function (?ServiceVisit $record): string {
                        $v = $record?->vehicle;

                        return $v === null ? '' : sprintf('%s %s, %d — %s', $v->brand, $v->model, $v->year, $v->vin);
                    }),
                ])
                ->columnSpanFull(),
            Section::make(__('Tashrif'))
                ->icon('heroicon-o-clipboard-document')
                ->schema(VisitForm::details())
                ->columnSpanFull(),
            Section::make(__('Ishlar'))
                ->icon('heroicon-o-wrench')
                ->schema([VisitForm::items()])
                ->columnSpanFull(),
            Section::make(__("Qo'shimcha dalillar"))
                ->icon('heroicon-o-camera')
                ->description(__("Avval yuklangan dalillar ko'rish sahifasida."))
                ->schema(VisitForm::evidence())
                ->collapsible()
                ->columnSpanFull(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var ServiceVisit $record */
        $record = $this->getRecord();

        $data['visit_date'] = $record->visit_date->toDateString();
        $data['items'] = VisitForm::itemsState($record);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var ServiceVisit $record */
        Gate::authorize('update', $record);

        /** @var User $user */
        $user = Auth::user();

        return DomainGuard::run(static fn (): ServiceVisit => DB::transaction(static function () use ($user, $record, $data): ServiceVisit {
            $visit = app(UpdateDraftVisit::class)->handle($user, $record, VisitForm::visitPayload($data));

            VisitForm::storeEvidence($user, $visit, $data);

            return $visit;
        }));
    }

    protected function getSavedNotificationTitle(): string
    {
        return __('Qoralama saqlandi');
    }

    protected function getRedirectUrl(): string
    {
        return ServiceVisitResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()->label(__("Ko'rish")),
            VisitActions::submit(redirectToView: true)
                ->modalDescription(__("Saqlanmagan o'zgarishlar yuborilmaydi — avval saqlang. Yuborilgandan keyin ishlarni o'zgartirib bo'lmaydi.")),
        ];
    }
}
