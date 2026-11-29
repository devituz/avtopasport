<?php

declare(strict_types=1);

namespace App\Notifications;

use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Traits\Localizable;

/**
 * FR-11 bildirishnomalari uchun umumiy asos.
 *
 * `notifications.data` Filament formatida yoziladi (`format = filament`, title/body/icon/actions) —
 * aks holda Filament qo'ng'irog'i (`databaseNotifications()`) yozuvni ko'rmaydi. Shu ma'lumotga
 * domen kalitlari (`type`, `*_public_id`) va `url` qo'shiladi: garaj (Inertia) ham, testlar ham shu yozuvdan o'qiydi.
 */
abstract class AppNotification extends Notification
{
    use Localizable;
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return $this->toArray($notifiable);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        // Matn OLUVCHINING tilida yoziladi (users.locale, bo'lmasa standart til).
        $locale = $notifiable instanceof HasLocalePreference ? $notifiable->preferredLocale() : null;

        return $this->withLocale($locale ?? (string) config('app.locale'), fn (): array => self::payload(
            title: $this->title($notifiable),
            body: $this->body($notifiable),
            icon: $this->icon(),
            color: $this->color(),
            url: $this->url($notifiable),
            meta: ['type' => $this->type(), ...$this->meta($notifiable)],
        ));
    }

    /**
     * Filament xabari + domen kalitlari. Eski (oddiy massiv) yozuvlarni yangilovchi migratsiya ham shuni ishlatadi.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public static function payload(string $title, string $body, string $icon, string $color, ?string $url, array $meta = []): array
    {
        $notification = FilamentNotification::make()
            ->title($title)
            ->body($body)
            ->icon($icon)
            ->iconColor($color);

        if ($url !== null) {
            $notification->actions([
                Action::make('view')
                    ->label(__('Ko‘rish'))
                    ->url($url)
                    ->markAsRead(),
            ]);
        }

        return [
            ...$notification->getDatabaseMessage(),
            ...$meta,
            'url' => $url,
        ];
    }

    abstract protected function type(): string;

    abstract protected function title(object $notifiable): string;

    abstract protected function body(object $notifiable): string;

    abstract protected function icon(): string;

    abstract protected function color(): string;

    /**
     * Bildirishnoma ochadigan sahifa (nisbiy yo'l): ega → garaj, ustaxona admini → `/workshop/{slug}/...`.
     */
    abstract protected function url(object $notifiable): ?string;

    /**
     * @return array<string, mixed>
     */
    abstract protected function meta(object $notifiable): array;
}
