<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Ownership\AcceptTransfer;
use App\Actions\Ownership\CancelTransfer;
use App\Actions\Ownership\DeclineTransfer;
use App\Actions\Ownership\InitiateTransfer;
use App\Http\Requests\StoreTransferRequest;
use App\Models\Ownership;
use App\Models\OwnershipTransfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\PhoneNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class TransferController extends Controller
{
    public function store(StoreTransferRequest $request, Vehicle $vehicle, InitiateTransfer $initiate): RedirectResponse
    {
        Gate::authorize('manage', $vehicle);

        /** @var User $user */
        $user = $request->user();
        $phone = (string) $request->validated('phone');

        // O'ziga topshirish — xato toast'da emas, telefon maydoni ostida (varaq ochiq qoladi).
        if ($phone === $user->phone) {
            throw ValidationException::withMessages(['phone' => __("Egalikni o'zingizga topshirib bo'lmaydi. Yangi egasining telefon raqamini kiriting.")]);
        }

        $transfer = $initiate->handle($user, $vehicle, $phone);

        $linked = $transfer->getAttribute('to_user_id') !== null;

        if ($transfer->wasRecentlyCreated) {
            return back()->with('success', $linked
                ? __('Topshirish taklifi :phone raqamiga yuborildi. U 72 soat ichida garajida qabul qilishi kerak.', ['phone' => PhoneNormalizer::display($transfer->to_phone)])
                : __("Taklif yaratildi, lekin :phone raqami hali ro'yxatdan o'tmagan. U ro'yxatdan o'tgach, shu sahifada \"Taklifni yangilash\" tugmasini bosing — shundan keyin u taklifni qabul qila oladi.", ['phone' => PhoneNormalizer::display($transfer->to_phone)]));
        }

        return back()->with('success', $linked
            ? __("Taklif yangilandi: :phone raqami egasi endi uni garajida ko'radi va 72 soat ichida qabul qila oladi.", ['phone' => PhoneNormalizer::display($transfer->to_phone)])
            : __("Taklif muddati uzaytirildi, lekin :phone raqami hali ro'yxatdan o'tmagan. U ro'yxatdan o'tgach, taklifni yana bir marta yangilang.", ['phone' => PhoneNormalizer::display($transfer->to_phone)]));
    }

    public function accept(Request $request, OwnershipTransfer $transfer, AcceptTransfer $accept): RedirectResponse
    {
        Gate::authorize('accept', $transfer);

        /** @var User $user */
        $user = $request->user();
        /** @var Ownership $ownership */
        $ownership = $accept->handle($user, $transfer);

        /** @var Vehicle $vehicle */
        $vehicle = Vehicle::query()->findOrFail($ownership->vehicle_id);

        return redirect()->route('vehicles.show', $vehicle)
            ->with('success', __('Tabriklaymiz! Mashina endi sizning garajingizda.'));
    }

    public function decline(Request $request, OwnershipTransfer $transfer, DeclineTransfer $decline): RedirectResponse
    {
        Gate::authorize('decline', $transfer);

        /** @var User $user */
        $user = $request->user();
        $decline->handle($user, $transfer);

        return back()->with('success', __('Taklif rad etildi.'));
    }

    public function cancel(Request $request, OwnershipTransfer $transfer, CancelTransfer $cancel): RedirectResponse
    {
        Gate::authorize('cancel', $transfer);

        /** @var User $user */
        $user = $request->user();
        $cancel->handle($user, $transfer);

        return back()->with('success', __('Topshirish taklifi bekor qilindi.'));
    }
}
