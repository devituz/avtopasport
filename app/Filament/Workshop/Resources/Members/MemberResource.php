<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Resources\Members;

use App\Actions\Workshops\InviteMember;
use App\Enums\WorkshopRole;
use App\Filament\Workshop\Resources\Members\Pages\ListMembers;
use App\Filament\Workshop\Support\DomainGuard;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopMember;
use App\Support\AuditLogger;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/**
 * Xodimlar — faqat ustaxona admini (WorkshopPolicy::manageMembers). O'chirish yo'q, faqat faolsizlantirish (FR-4.5).
 */
final class MemberResource extends Resource
{
    protected static ?string $model = WorkshopMember::class;

    /** Avtomatik tenant global scope o'rniga qo'lda cheklash (policy so'rovlariga ta'sir qilmasligi uchun). */
    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|UnitEnum|null $navigationGroup = 'Ustaxona';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'xodim';

    protected static ?string $pluralModelLabel = 'Xodimlar';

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
                    ->label('Xodim')
                    ->placeholder("Taklif yuborilgan (ro'yxatdan o'tmagan)")
                    ->description(static fn (WorkshopMember $record): string => self::phoneOf($record))
                    ->searchable(query: static function (Builder $query, string $search): void {
                        $query->where(static fn (Builder $q) => $q
                            ->where('invited_phone', 'like', '%'.$search.'%')
                            ->orWhereHas('user', static fn (Builder $u) => $u
                                ->where('name', 'like', '%'.$search.'%')
                                ->orWhere('phone', 'like', '%'.$search.'%')));
                    }),
                TextColumn::make('role')
                    ->label('Rol')
                    ->badge()
                    ->formatStateUsing(static fn (WorkshopRole $state): string => $state->label())
                    ->color(static fn (WorkshopRole $state): string => $state->color()),
                IconColumn::make('active')
                    ->label('Faol')
                    ->boolean(),
                TextColumn::make('joined_at')
                    ->label("Qo'shilgan")
                    ->date('d.m.Y')
                    ->placeholder('Kutilmoqda'),
                TextColumn::make('inviter.name')
                    ->label('Taklif qilgan')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('invited_phone')
                    ->label('Taklif raqami')
                    ->fontFamily(FontFamily::Mono)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('active')->label('Faol'),
            ])
            ->recordActions([
                self::deactivateAction(),
                self::activateAction(),
            ])
            ->emptyStateHeading("Xodim yo'q")
            ->emptyStateDescription('Ustani telefon raqami orqali taklif qiling.')
            ->emptyStateIcon('heroicon-o-users');
    }

    public static function inviteAction(): Action
    {
        return Action::make('invite')
            ->label('Xodim taklif qilish')
            ->icon('heroicon-o-user-plus')
            ->visible(static fn (): bool => self::isTenantAdmin())
            ->modalHeading('Xodim taklif qilish')
            ->modalDescription("Foydalanuvchi ro'yxatdan o'tgan bo'lsa — darhol qo'shiladi, aks holda ro'yxatdan o'tganda avtomatik ulanadi.")
            ->modalSubmitActionLabel('Taklif qilish')
            ->schema([
                TextInput::make('phone')
                    ->label('Telefon raqami')
                    ->tel()
                    ->placeholder('+998 90 123 45 67')
                    ->required(),
                Select::make('role')
                    ->label('Rol')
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
                    ->title($member->isPendingInvite() ? 'Taklif yaratildi' : "Xodim qo'shildi")
                    ->body($member->isPendingInvite() ? "Foydalanuvchi ro'yxatdan o'tganda avtomatik ulanadi." : null)
                    ->send();
            });
    }

    private static function deactivateAction(): Action
    {
        return Action::make('deactivate')
            ->label('Faolsizlantirish')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->authorize('update')
            ->visible(static fn (WorkshopMember $record): bool => $record->active)
            ->requiresConfirmation()
            ->modalHeading('Xodimni faolsizlantirasizmi?')
            ->modalDescription('Xodim panelga kira olmaydi. Uning yozuvlari saqlanib qoladi. Keyin qayta faollashtirish mumkin.')
            ->action(static function (WorkshopMember $record): void {
                Gate::authorize('update', $record);
                $actor = self::user();

                // Eslatma: hujjatda alohida Action yo'q (needs: Workshops\SetMemberActive).
                DB::transaction(static function () use ($record, $actor): void {
                    $record->update(['active' => false]);
                    AuditLogger::log('workshop.member_deactivated', $record, ['active' => true], ['active' => false], $actor);
                });

                Notification::make()->success()->title('Xodim faolsizlantirildi')->send();
            });
    }

    private static function activateAction(): Action
    {
        return Action::make('activate')
            ->label('Faollashtirish')
            ->icon('heroicon-o-arrow-path')
            ->color('success')
            ->authorize('update')
            ->visible(static fn (WorkshopMember $record): bool => ! $record->active)
            ->requiresConfirmation()
            ->action(static function (WorkshopMember $record): void {
                Gate::authorize('update', $record);
                $workshop = self::tenant();
                Gate::authorize('manageMembers', $workshop);

                // InviteMember faolsiz a'zoni qayta faollashtiradi (audit: workshop.member_reactivated).
                DomainGuard::run(static fn (): WorkshopMember => app(InviteMember::class)->handle(
                    self::user(),
                    $workshop,
                    self::phoneOf($record),
                    $record->role,
                ));

                Notification::make()->success()->title('Xodim qayta faollashtirildi')->send();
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
