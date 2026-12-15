<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Sharing\ResolveShareLink;
use App\Enums\ReportRequestStatus;
use App\Http\Requests\StoreReportRequestRequest;
use App\Models\ReportRequest;
use App\Models\ShareLink;
use App\Models\Vehicle;
use App\Support\Pricing;
use App\Support\ShareAccess;
use App\Support\SupportContact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pul qayerda so'raladi:
 *  1) ulashilgan havola (/s/{token}) narx > 0 bo'lsa yopiq — jismoniy shaxs yoki bank/tashkilot o'z narxini
 *     Payme/Click'da to'lab «To'lov qildim» bosadi → tarix `access_hours` soat ochiladi;
 *  2) bank havolasiz ham VIN bo'yicha so'rashi mumkin (/hisobot) → to'lov sahifasi.
 * Sayt pulni tekshirmaydi: «To'lov qildim» admin panelda «tekshiring» belgisi bilan chiqadi, admin bekor qila oladi.
 */
final class ReportRequestController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Public/ReportRequest', [
            'price' => Pricing::price(ReportRequest::TYPE_BANK),
        ]);
    }

    public function store(StoreReportRequestRequest $request): RedirectResponse
    {
        $vin = (string) $request->validated('vin');
        $amount = Pricing::price(ReportRequest::TYPE_BANK);

        $report = ReportRequest::query()->create([
            'type' => ReportRequest::TYPE_BANK,
            'vin' => $vin,
            'vehicle_id' => Vehicle::query()->where('vin', $vin)->value('id'),
            'organization' => $request->validated('organization'),
            'contact_name' => $request->validated('contact_name'),
            'phone' => $request->validated('phone'),
            'purpose' => $request->validated('purpose'),
            'amount' => $amount,
            'status' => $amount > 0 ? ReportRequestStatus::AwaitingPayment : ReportRequestStatus::New,
        ]);

        return redirect()->route('pay.show', $report);
    }

    /**
     * Pullik havola: «To'lov qildim» — so'rov yaratiladi va shu brauzerga tarix ochiladi.
     */
    public function unlock(Request $request, string $token, ResolveShareLink $resolve): RedirectResponse
    {
        $data = $request->validate([
            'payer' => ['required', Rule::in(['person', 'bank'])],
            'organization' => ['required_if:payer,bank', 'nullable', 'string', 'min:2', 'max:255'],
            'channel' => ['required', Rule::in(['payme', 'click'])],
        ]);

        /** @var ShareLink $link */
        $link = $resolve->handle($token);
        /** @var Vehicle $vehicle */
        $vehicle = $link->vehicle()->firstOrFail();

        $type = $data['payer'] === 'bank' ? ReportRequest::TYPE_BANK : ReportRequest::TYPE_PREMIUM;
        $amount = Pricing::price($type);

        $report = ReportRequest::query()->create([
            'type' => $type,
            'vin' => $vehicle->vin,
            'vehicle_id' => $vehicle->getKey(),
            'share_link_id' => $link->getKey(),
            'organization' => $type === ReportRequest::TYPE_BANK ? trim((string) $data['organization']) : null,
            'channel' => $data['channel'],
            'amount' => $amount,
            'status' => ReportRequestStatus::Paid,
            'paid_at' => now(),
            'access_until' => now()->addHours(Pricing::accessHours()),
            'admin_note' => __('Foydalanuvchi «To‘lov qildim» bosdi — pul tushganini tekshiring.'),
        ]);

        ShareAccess::remember($request, $report);

        return redirect()->route('share.public', ['token' => $token]);
    }

    public function pay(ReportRequest $reportRequest): Response
    {
        $r = $reportRequest;
        $awaiting = $r->status === ReportRequestStatus::AwaitingPayment;

        return Inertia::render('Public/Payment', [
            'request' => [
                'public_id' => $r->public_id,
                'number' => 'AT-'.str_pad((string) $r->id, 5, '0', STR_PAD_LEFT),
                'type_label' => $r->typeLabel(),
                'vin' => $r->vin,
                'organization' => $r->organization,
                'amount' => $r->amount,
                'status' => $r->status->value,
                'status_label' => $r->status->label(),
            ],
            'payment' => $awaiting ? Pricing::payment() : null,
            'paymeUrl' => $awaiting ? Pricing::paymeUrl($r->public_id, $r->amount) : null,
            'clickUrl' => $awaiting ? Pricing::clickUrl($r->public_id, $r->amount) : null,
            'supportContact' => SupportContact::value(),
        ]);
    }

    /**
     * Bank so'rovi: «To'lov qildim» — admin tekshiradi va hisobotni yuboradi.
     */
    public function markPaid(Request $request, ReportRequest $reportRequest): RedirectResponse
    {
        $data = $request->validate(['channel' => ['required', Rule::in(['payme', 'click', 'transfer'])]]);

        if ($reportRequest->status === ReportRequestStatus::AwaitingPayment) {
            $reportRequest->update([
                'status' => ReportRequestStatus::Paid,
                'channel' => $data['channel'],
                'paid_at' => now(),
                'admin_note' => __('Foydalanuvchi «To‘lov qildim» bosdi — pul tushganini tekshiring.'),
            ]);
        }

        return redirect()->route('pay.show', $reportRequest);
    }
}
