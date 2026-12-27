<?php

namespace App\Http\Controllers;

use App\Identity\IdentityVerification;
use App\Models\IdentitatesVerifikacija;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IdentityController extends Controller
{
    public function __construct(private IdentityVerification $verification) {}

    public function show(Request $request): JsonResponse
    {
        return $this->response($this->verification->current($request->user()));
    }

    public function store(Request $request): JsonResponse
    {
        $method = $this->input($request, 'method');

        return $this->response($this->verification->start($request->user(), $method), 201);
    }

    public function decide(Request $request, string $session): JsonResponse
    {
        $action = $this->input($request, 'action');

        return $this->response($this->verification->decide($request->user(), $session, $action));
    }

    private function input(Request $request, string $field): string
    {
        abort_unless(IdentityVerification::demoEnabled(), 404);
        abort_unless(array_keys($request->all()) === [$field], 422);

        return $request->validate([$field => 'required|string|max:24'])[$field];
    }

    private function response(?IdentitatesVerifikacija $session, int $code = 200): JsonResponse
    {
        $data = $session?->ownerSummary() ?? ['status' => 'unverified', 'is_demo' => true];
        if ($data['status'] === 'pending') {
            $data += $session->only(['session_id', 'challenge']);
        } elseif ($session) {
            $data['failure_reason'] = $session->expired() ? 'expired' : $session->failure_reason;
        }

        return response()->json($data, $code)->header('Cache-Control', 'private, no-store');
    }
}
