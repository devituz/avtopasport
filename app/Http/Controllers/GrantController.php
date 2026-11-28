<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Access\IssueGrantCode;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class GrantController extends Controller
{
    public function store(Request $request, Vehicle $vehicle, IssueGrantCode $issue): RedirectResponse
    {
        Gate::authorize('manage', $vehicle);

        /** @var User $user */
        $user = $request->user();
        $code = $issue->handle($user, $vehicle);

        // Ochiq kod faqat shu javobda (flash) ko'rsatiladi, bazada faqat hash.
        return back()->with('grant', [
            'vehicle' => $vehicle->public_id,
            'code' => $code,
            'expires_at' => now()->addMinutes(IssueGrantCode::CODE_TTL_MINUTES)->toIso8601String(),
            'ttl_seconds' => IssueGrantCode::CODE_TTL_MINUTES * 60,
        ]);
    }
}
