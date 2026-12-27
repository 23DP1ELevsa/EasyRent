<?php

namespace App\Http\Controllers;

use App\Models\Atsauksme;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Models\LietotajaIerobezojums as Restriction;
use App\Support\AccountRestrictions;
use App\Models\Transportlidzeklis;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AtsauksmeController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'transportlidzeklis_id' => ['nullable', 'integer',
                Rule::exists('transportlidzeklis', 'transportlidzeklis_id')->whereNot('statuss', Transportlidzeklis::DRAFT)],
        ]);

        $baseStatsQuery = Atsauksme::visible()->whereHas('transportlidzeklis', fn ($query) => $query->listed());
        $query = (clone $baseStatsQuery)->with(Atsauksme::PUBLIC_AUTHOR_RELATIONS)
            ->orderByDesc('datums')
            ->orderByDesc('created_at');

        if (!empty($data['transportlidzeklis_id'])) {
            $query->where('transportlidzeklis_id', $data['transportlidzeklis_id']);
        }

        $reviews = $query->get();

        if (!empty($data['transportlidzeklis_id'])) {
            $baseStatsQuery->where('transportlidzeklis_id', $data['transportlidzeklis_id']);
        }

        $overallCount = (clone $baseStatsQuery)->count();
        $overallAverage = $overallCount > 0
            ? round((float) (clone $baseStatsQuery)->avg('vertejums'), 2)
            : null;

        $vehicleStats = (clone $baseStatsQuery)
            ->select('transportlidzeklis_id')
            ->selectRaw('ROUND(AVG(vertejums), 2) as videjais_vertejums')
            ->selectRaw('COUNT(*) as atsauksmju_skaits')
            ->groupBy('transportlidzeklis_id')
            ->withCasts(['videjais_vertejums' => 'float', 'atsauksmju_skaits' => 'integer'])
            ->get();

        return response()->json([
            'atsauksmes' => $reviews,
            'statistika' => [
                'kopejais_vertejums' => $overallAverage,
                'kopejais_atsauksmju_skaits' => $overallCount,
                'transportlidzekli' => $vehicleStats,
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'rezervacija_id' => ['required', 'integer', 'min:1'],
            'vertejums' => ['required', 'integer', 'between:1,5'],
            'komentars' => ['nullable', 'string', 'max:2000'],
        ]);

        $klients = $this->resolveAuthorizedClient($request);
        if (!$klients) {
            return response()->json(['message' => __('app.reviewSignInToAdd')], 403);
        }

        $booking = $klients->rezervacijas()->findOrFail($data['rezervacija_id']);
        try {
            $review = DB::transaction(function () use ($request, $booking, $data) {
                $locked = $this->lockReviewableBooking($request->user(), $booking);
                abort_if($locked->review()->exists(), 409, __('trust.review_exists'));

                return $locked->review()->create([
                    'klients_id' => $locked->klients_id,
                    'transportlidzeklis_id' => $locked->transportlidzeklis_id,
                    'vertejums' => $data['vertejums'],
                    'komentars' => $data['komentars'] ?? null,
                    'datums' => now()->toDateString(),
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, __('trust.review_exists'));
        }

        return response()->json([
            'message' => __('app.reviewAdded'),
            'atsauksme' => $review->load(Atsauksme::PUBLIC_AUTHOR_RELATIONS),
        ], 201);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'vertejums' => ['required', 'integer', 'between:1,5'],
            'komentars' => ['nullable', 'string', 'max:2000'],
        ]);

        $klients = $this->resolveAuthorizedClient($request);
        if (!$klients) {
            return response()->json(['message' => __('app.reviewSignInToEdit')], 403);
        }

        $review = Atsauksme::find($id);
        if (!$review) {
            return response()->json(['message' => __('app.reviewNotFound')], 404);
        }

        if ((int) $review->klients_id !== (int) $klients->klients_id) {
            return response()->json(['message' => __('app.reviewEditForbidden')], 403);
        }

        $booking = $klients->rezervacijas()->find($review->rezervacija_id);
        abort_unless($booking, 409, __('trust.review_requires_return'));
        DB::transaction(function () use ($request, $booking, $review, $data) {
            $locked = $this->lockReviewableBooking($request->user(), $booking);
            $review = $locked->review()->whereKey($review->getKey())->visible()->lockForUpdate()->firstOrFail();
            $review->update([
                'vertejums' => $data['vertejums'],
                'komentars' => $data['komentars'] ?? null,
            ]);
        }, 3);

        return response()->json([
            'message' => __('app.reviewUpdated'),
            'atsauksme' => $review->refresh()->load(Atsauksme::PUBLIC_AUTHOR_RELATIONS),
        ]);
    }

    private function lockReviewableBooking(Persona $actor, Rezervacija $booking): Rezervacija
    {
        $vehicle = $booking->transportlidzeklis()->with('sniedzejs')->firstOrFail();
        $ownerId = (int) $vehicle->sniedzejs->persona_id;
        abort_if($ownerId === (int) $actor->getKey(), 403, __('trust.review_self'));
        $accounts = Persona::lockActiveAccounts($actor->getKey(), $ownerId);
        $account = $accounts[$actor->getKey()];
        AccountRestrictions::assertCurrent($actor, $account);
        AccountRestrictions::assertAllowed($account, Restriction::REVIEW);
        abort_unless($account->loma === 'klients', 403, __('app.reviewSignInToAdd'));
        abort_unless($vehicle->sniedzejs()->publicProfile()->exists(), 404, __('app.notFound'));

        Transportlidzeklis::whereKey($vehicle->getKey())->lockForUpdate()->firstOrFail();
        $locked = Rezervacija::whereKey($booking->getKey())->where('klients_id', $booking->klients_id)
            ->where('transportlidzeklis_id', $vehicle->getKey())->successfullyCompleted()->lockForUpdate()->first();
        abort_unless($locked, 409, __('trust.review_requires_return'));

        return $locked;
    }

    private function resolveAuthorizedClient(Request $request): ?\App\Models\Klients
    {
        $persona = $request->user()?->load('klients');

        if (!$persona || $persona->loma !== 'klients') {
            return null;
        }

        return $persona->klients;
    }
}
