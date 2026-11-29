<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Qo'llab-quvvatlash aloqasi va unga bog'liq yagona matnlar (FR-2.2).
 */
final class SupportContact
{
    public static function value(): ?string
    {
        $contact = trim((string) config('app.support_contact', ''));

        return $contact === '' ? null : $contact;
    }

    /**
     * "Bu VIN band" holati: MVP'da ilova ichida da'vo jarayoni yo'q — faqat mavjud yo'llar aytiladi.
     */
    public static function vinTakenMessage(): string
    {
        $contact = self::value();

        return $contact !== null
            ? __("Bu VIN boshqa foydalanuvchiga biriktirilgan. Mashina sizniki bo'lsa: (1) oldingi egasidan ilovada «Egalikni topshirish»ni so'rang; (2) buning iloji bo'lmasa, texpasport bilan qo'llab-quvvatlashga murojaat qiling: :contact.", ['contact' => $contact])
            : __("Bu VIN boshqa foydalanuvchiga biriktirilgan. Mashina sizniki bo'lsa: (1) oldingi egasidan ilovada «Egalikni topshirish»ni so'rang; (2) buning iloji bo'lmasa, texpasport bilan qo'llab-quvvatlashga murojaat qiling.");
    }
}
