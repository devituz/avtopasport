<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Disputes\OpenDispute;
use App\Actions\Services\AcknowledgeVisit;
use App\Http\Requests\DisputeVisitRequest;
use App\Models\ServiceVisit;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class VisitController extends Controller
{
    public function acknowledge(Request $request, ServiceVisit $visit, AcknowledgeVisit $acknowledge): RedirectResponse
    {
        Gate::authorize('acknowledge', $visit);

        /** @var User $user */
        $user = $request->user();
        $acknowledge->handle($user, $visit);

        return back()->with('success', __('Rahmat! Yozuv siz tomondan tasdiqlandi — bu uning ishonch balini oshiradi.'));
    }

    public function dispute(DisputeVisitRequest $request, ServiceVisit $visit, OpenDispute $openDispute): RedirectResponse
    {
        Gate::authorize('dispute', $visit);

        /** @var User $user */
        $user = $request->user();
        $openDispute->handle($user, $visit, (string) $request->validated('reason'));

        return back()->with('success', __("E'tiroz qabul qilindi. Ustaxona javob beradi, so'ng moderator hal qiladi."));
    }
}
