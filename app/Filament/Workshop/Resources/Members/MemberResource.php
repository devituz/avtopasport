<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Resources\Members;

use App\Actions\Workshops\ChangeMemberRole;
use App\Actions\Workshops\InviteMember;
use App\Actions\Workshops\SetMemberActive;
use App\Enums\WorkshopRole;
use App\Filament\Workshop\Resources\Members\Pages\ListMembers;
use App\Filament\Workshop\Support\DomainGuard;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopMember;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Xodimlar — faqat ustaxona admini (WorkshopPolicy::manageMembers). O'chirish yo'q, faqat faolsizlantirish (FR-4.5).
 */
final class MemberResource extends Resource
{
    protected static ?string $model = WorkshopMember::class;

    // Ko'p so'zli yorliq ("Xizmat tashriflari") Filament tomonidan har so'zi katta harf qilinmasin.
    protected static bool $hasTitleCaseModelLabel = false;

    /** Avtomatik tenant global scope o'rniga qo'lda cheklash (policy so'rovlariga ta'sir qilmasligi uchun). */
    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    public static function getNavigationGroup(): string
    {
        return __('Ustaxona');
    }

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('xodim');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Xodimlar');
    }

    protected static ?string $slug = 'members';

    public static function canAccess(): bool
    {
        return self::isTenantAdmin();
    }

    public static function canViewAny(): bool
    {
        return self::isTenantAdmin();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * @return Builder<WorkshopMember>
     */
    public static function getEloquentQuery(): Builder
    {
        $tenant = Filament::getTenant();

        /** @var Builder<WorkshopMember> $query */
        $query = parent::getEloquentQuery();

        return $query
            ->where('workshop_id', $tenant?->getKey() ?? 0)
            ->with(['user', 'inviter']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->striped()
            ->columns([
                TextColumn::make('user.name')
                    ->label(__('Xodim'))
                    // Kutilayotgan taklifda ham telefon ko'rinsin: bo'sh holat (placeholder) description'ni chiqarmaydi.
                    ->state(static fn (WorkshopMember $record): string => $record->user !== null ? $record->user->name : __("Taklif yuborilgan (ro'yxatdan o'tmagan)"))
                    ->description(static fn (WorkshopMember $record): string => self::phoneOf($record))
                    ->searchable(query: static function (Builder $query, string $search): void {
                        $query->where(static fn (Builder $q) => $q
                            ->where('invited_phone', 'like', '%'.$search.'%')
                            ->orWhereHas('user', static fn (Builder $u) => $u
                                ->where('name', 'like', '%'.$search.'%')
                                ->orWhere('phone', 'like', '%'.$search.'%')));
                    }),
                TextColumn::make('role')
                    ->label(__('Rol'))
                    ->badge()
                    ->formatStateUsing(static fn (WorkshopRole $state): string => $state->label())
                    ->color(static fn (WorkshopRole $state): string => $state->color()),
                IconColumn::make('active')
                    ->label(__('Faol'))
                    ->boolean(),
                TextColumn::make('joined_at')
                    ->label(__("Qo'shilgan"))
                    ->date('d.m.Y')
                    ->placeholder(__('Kutilmoqda')),
                TextColumn::make('inviter.name')
                    ->label(__('Taklif qilgan'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('invited_phone')
                    ->label(__('Taklif raqami'))
                    ->fontFamily(FontFamily::Mono)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('active')->label(__('Faol')),
            ])
            ->recordActions([
                self::changeRoleAction(),
                self::deactivateAction(),
                self::activateAction(),
            ])
            ->emptyStateHeading(__("Xodim yo'q"))
            ->emptyStateDescription(__('Ustani telefon raqami orqali taklif qiling.'))
            ->emptyStateIcon('heroicon-o-users');
    }

    public static function inviteAction(): Action
    {
        return Action::make('invite')
            ->label(__('Xodim taklif qilish'))
            ->icon('heroicon-o-user-plus')
            ->visible(static fn (): bool => self::isTenantAdmin())
            ->modalHeading(__('Xodim taklif qilish'))
            ->modalDescription(__("Foydalanuvchi ro'yxatdan o'tgan bo'lsa — darhol qo'shiladi, aks holda ro'yxatdan o'tganda avtomatik ulanadi."))
            ->modalSubmitActionLabel(__('Taklif qilish'))
            ->schema([
                TextInput::make('phone')
                    ->label(__('Telefon raqami'))
                    ->tel()
            // Filament tel() o'z qattiq regex'ini qo'yadi: "+998 (90) ...", Telegram NBSP, tab rad etilardi.
            // Tekshiruvni PhoneNormalizer qiladi (raqam bo'lmagan hamma belgini olib tashlaydi).
                    ->telRegex('/^[\s\S]*$/u')
                    ->placeholder('+998 90 123 45 67')
                    ->required(),
                Select::make('role')
                    ->label(__('Rol'))
                    ->options(WorkshopRole::options())
                    ->default(WorkshopRole::Mechanic->value)
                    ->native(false)
                    ->required(),
            ])
            ->action(static function (array $data): void {
                $workshop = self::tenant();
                Gate::authorize('manageMembers', $workshop);

                $member = DomainGuard::run(static fn (): WorkshopMember => app(InviteMember::class)->handle(
                    self::user(),
                    $workshop,
                    (string) $data['phone'],
                    WorkshopRole::from((string) $data['role']),
                ));

                Notification::make()
                    ->success()
                    ->title($member->isPendingInvite() ? __('Taklif yaratildi') : __("Xodim qo'shildi"))
                    ->body($member->isPendingInvite() ? __("Foydalanuvchi ro'yxatdan o'tganda avtomatik ulanadi.") : null)
                    ->send();
            });
    }

    /**
     * TZ 2.3: admin xodim rolini o'zgartiradi (o'zinikini emas — WorkshopMemberPolicy::update; oxirgi adminni emas — Action).
     */
    private static function changeRoleAction(): Action
    {
        return Action::make('changeRole')
            ->label(__("Rolni o'zgartirish"))
            ->icon('heroicon-o-arrows-right-left')
            ->color('gray')
            ->authorize('update')
            ->modalHeading(__("Xodim rolini o'zgartirish"))
            ->modalDescription(__('Admin xodimlarni boshqaradi, tashriflarni tasdiqlaydi va nizolarga javob beradi. Usta tashrif kiritadi va tasdiqqa yuboradi.'))
            ->modalSubmitActionLabel(__('Saqlash'))
            ->fillForm(static fn (WorkshopMember $record): array => ['role' => $record->role->value])
            ->schema([
                Select::make('role')
                    ->label(__('Yangi rol'))
                    ->options(WorkshopRole::options())
                    ->native(false)
                    ->required(),
            ])
            ->action(static function (WorkshopMember $record, array $data): void {
                Gate::authorize('update', $record);

                $role = WorkshopRole::from((string) $data['role']);

                DomainGuard::run(static fn (): WorkshopMember => app(ChangeMemberRole::class)->handle(self::user(), $record, $role));

                Notification::make()->success()->title(__("Rol o'zgartirildi"))->body(__('Yangi rol: :role', ['role' => $role->label()]))->send();
            });
    }

    private static function deactivateAction(): Action
    {
        return Action::make('deactivate')
            ->label(__('Faolsizlantirish'))
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->authorize('update')
            ->visible(static fn (WorkshopMember $record): bool => $record->active)
            ->requiresConfirmation()
            ->modalHeading(__('Xodimni faolsizlantirasizmi?'))
            ->modalDescription(__('Xodim panelga kira olmaydi. Uning yozuvlari saqlanib qoladi. Keyin qayta faollashtirish mumkin.'))
            ->action(static function (WorkshopMember $record): void {
                Gate::authorize('update', $record);

                DomainGuard::run(static fn (): WorkshopMember => app(SetMemberActive::class)->handle(self::user(), $record, false));

                Notification::make()->success()->title(__('Xodim faolsizlantirildi'))->send();
            });
    }

    private static function activateAction(): Action
    {
        return Action::make('activate')
            ->label(__('Faollashtirish'))
            ->icon('heroicon-o-arrow-path')
            ->color('success')
            ->authorize('update')
            ->visible(static fn (WorkshopMember $record): bool => ! $record->active)
            ->requiresConfirmation()
            ->action(static function (WorkshopMember $record): void {
                Gate::authorize('update', $record);

                DomainGuard::run(static fn (): WorkshopMember => app(SetMemberActive::class)->handle(self::user(), $record, true));

                Notification::make()->success()->title(__('Xodim qayta faollashtirildi'))->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMembers::route('/'),
        ];
    }

    private static function phoneOf(WorkshopMember $record): string
    {
        $user = $record->user;

        return (string) ($user !== null ? $user->phone : $record->getAttribute('invited_phone'));
    }

    private static function isTenantAdmin(): bool
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Workshop && Gate::allows('manageMembers', $tenant);
    }

    private static function tenant(): Workshop
    {
        $tenant = Filament::getTenant();
        abort_unless($tenant instanceof Workshop, 404);

        return $tenant;
    }

    private static function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
