<?php

namespace App\Http\Controllers;

use App\Models\AdministratoraDarbiba;
use App\Models\ChatMessage;
use App\Models\DrosibasNauda;
use App\Models\Atsauksme;
use App\Models\LietotajaIerobezojums as Restriction;
use App\Models\Maksajums;
use App\Models\ParkapumaZinojums as Report;
use App\Models\Persona;
use App\Models\Pretenzija;
use App\Models\Rezervacija;
use App\Models\TransportliedzieklsVeids;
use App\Models\Transportlidzeklis;
use App\Support\AdminChanges;
use App\Support\AdminRentals;
use App\Support\AdminTrends;
use App\Support\DrivingLicence;
use App\Support\RentalPricing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class AdminDataController extends Controller
{
    private const PERSON = 'persona_id,vards,uzvards';
    private const VEHICLE = 'transportlidzeklis_id,sniedzejs_id,veids_id,marka,modelis,statuss';
    private const ROLES = ['klients', 'pakalpojumu_sniedzejs', 'administrators'];

    public function dashboard(Request $request): JsonResponse
    {
        $data = $request->validate(['days' => ['integer', Rule::in([7, 30, 90])]]);
        $days = (int) ($data['days'] ?? 30);
        $roles = Persona::selectRaw('loma, COUNT(*) as total')->groupBy('loma')->pluck('total', 'loma');
        $states = AdminRentals::lifecycle(Rezervacija::query())->selectRaw('COUNT(*) AS total')
            ->groupBy('lifecycle')->pluck('total', 'lifecycle');
        $paid = Maksajums::where('statuss', 'apstiprinats');

        return response()->json([
            ...AdminTrends::period($days),
            ...AdminRentals::attention(),
            'lifecycle' => $states,
            'awaiting_deposits' => DrosibasNauda::where('statuss', 'awaiting_return')->count(),
            'users' => $roles->sum(),
            'roles' => $roles,
            'vehicles' => Transportlidzeklis::where('statuss', '!=', Transportlidzeklis::DRAFT)->count(),
            'active_vehicles' => Transportlidzeklis::listed()->published()->count(),
            'hidden_vehicles' => Transportlidzeklis::whereNotNull('moderation_hidden_at')->count(),
            'bookings' => Rezervacija::selectRaw('apmaksas_statuss, COUNT(*) as total')->groupBy('apmaksas_statuss')->pluck('total', 'apmaksas_statuss'),
            'test_payment_volume' => (clone $paid)->where('is_test', true)->whereNotNull('rekins')->sum('summa'),
            'confirmed_payment_volume' => $paid->whereNull('is_test')->sum('summa'),
            'active_restrictions' => Restriction::active()->count(),
            'open_reports' => Report::whereIn('statuss', Report::OPEN)->count(),
            'recent_bookings' => AdminRentals::lifecycle(Rezervacija::select('rezervacija_id', 'transporta_snapshot', 'transportlidzeklis_id', 'izveides_datums', 'apmaksas_statuss')->with('transportlidzeklis:'.self::VEHICLE))->latest('rezervacija_id')->limit(6)->get(),
            'recent_actions' => $this->auditQuery()->latest('darbiba_id')->limit(6)->get(),
        ]);
    }

    public function users(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'role' => [Rule::in(self::ROLES)],
            'verified' => ['boolean'],
            'identity' => [Rule::in(['unverified', 'pending', 'verified', 'failed'])],
            'status' => [Rule::in(['current', 'active', 'blocked', 'deleted', 'restricted'])],
            'restriction' => [Rule::in(Restriction::TYPES)],
            ...$this->dateRules(),
        ]);
        $query = $this->usersQuery();
        if (isset($filters['role'])) {
            $query->where('loma', $filters['role']);
        }
        if (isset($filters['verified'])) {
            $query->whereNull('email_verified_at', not: $request->boolean('verified'));
        }
        match ($filters['identity'] ?? null) {
            'unverified' => $query->whereDoesntHave('identity'),
            'verified' => $query->whereHas('identity', fn ($q) => $q->where('statuss', 'verified')),
            'pending' => $query->whereHas('identity', fn ($q) => $q->where('statuss', 'pending')->where('expires_at', '>', now())),
            'failed' => $query->whereHas('identity', fn ($q) => $q->where(fn ($q) => $q->where('statuss', 'failed')
                ->orWhere(fn ($q) => $q->where('statuss', 'pending')->where('expires_at', '<=', now())))),
            default => null,
        };
        match ($filters['status'] ?? null) {
            'current' => $query->whereNull('deleted_at'),
            'restricted' => $query->whereHas('restrictions', fn ($query) => $query->active()),
            'active' => $query->whereNull('deleted_at')->whereDoesntHave('restrictions', fn ($query) => $query->blocking()),
            'blocked' => $query->whereNull('deleted_at')->whereHas('restrictions', fn ($query) => $query->blocking()),
            'deleted' => $query->onlyTrashed(),
            default => null,
        };
        if (isset($filters['restriction'])) {
            $query->whereHas('restrictions', fn ($query) => $query->active()->where('veids', $filters['restriction']));
        }
        $this->dateFilters($query, $filters, 'created_at');

        return $this->page($request, $query, ['persona_id', 'vards', 'uzvards', 'epasts', 'loma', 'created_at', 'email_verified_at'],
            ['persona_id', 'vards', 'uzvards', 'epasts']);
    }

    public function user(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['restriction_page' => ['integer', 'between:1,100000']]);
        $user = $this->usersQuery()->findOrFail($id);
        // The activity predicate also drives the list filter and the write checks.
        $restrictions = $user->restrictions()->latest('ierobezojums_id')->paginate(15, pageName: 'restriction_page', page: $data['restriction_page'] ?? 1);
        $activeIds = $user->restrictions()->active()->whereKey($restrictions->getCollection()->modelKeys())->pluck('ierobezojums_id');
        $restrictions->through(fn ($row) => $row->toArray() + ['active' => $activeIds->contains($row->getKey())]);

        return response()->json([
            'user' => $user,
            'restrictions' => $restrictions,
            'bookings' => $this->forParticipant($this->bookingsQuery(), $id)->count(),
            'vehicles' => $this->vehiclesQuery()->whereHas('sniedzejs', fn ($query) => $query->where('persona_id', $id))->count(),
            'reviews' => $this->reviewsQuery()->whereHas('klients', fn ($query) => $query->where('persona_id', $id))->count(),
            'reports' => $this->reportsForUser($this->reportsQuery(), $id)->count(),
            'audit' => $this->auditForUser($this->auditQuery(), $id)->count(),
        ]);
    }

    public function vehicles(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => [Rule::in([Transportlidzeklis::PUBLISHED, Transportlidzeklis::UNPUBLISHED])],
            'visibility' => [Rule::in(['visible', 'hidden', 'archived', 'listed'])],
            'category' => ['integer', 'min:1'],
            'persona_id' => ['integer', 'min:1'],
            'missing_photos' => ['boolean'],
            'missing_licence' => ['boolean'],
        ]);
        $query = $this->vehiclesQuery()->without('discounts');
        if (isset($data['status'])) {
            if ($data['status'] === Transportlidzeklis::PUBLISHED) {
                $query->published();
            } else {
                $query->where('statuss', Transportlidzeklis::UNPUBLISHED);
            }
        }
        if (isset($data['persona_id'])) {
            $query->whereHas('sniedzejs', fn ($query) => $query->where('persona_id', $data['persona_id']));
        }
        if (isset($data['category'])) {
            $query->where('veids_id', $data['category']);
        }
        if (! empty($data['missing_photos'])) {
            $query->doesntHave('photos');
        }
        if (! empty($data['missing_licence'])) {
            $query->whereNull(DrivingLicence::FIELD);
        }
        match ($data['visibility'] ?? null) {
            'visible' => $query->listed(),
            'listed' => $query->listed()->published(),
            'hidden' => $query->whereNotNull('moderation_hidden_at'),
            'archived' => $query->whereNotNull('archived_at'),
            default => null,
        };

        return $this->page($request, $query, ['transportlidzeklis_id', 'marka', 'modelis', 'statuss', 'dienas_nomas_cena'],
            ['transportlidzeklis_id', 'marka', 'modelis', 'registracijas_numurs']);
    }

    public function vehicle(int $id): JsonResponse
    {
        return response()->json($this->vehiclesQuery()->findOrFail($id));
    }

    public function categories(Request $request): JsonResponse
    {
        $filters = $request->validate(['active' => ['boolean']]);
        $query = TransportliedzieklsVeids::withCount('transportlidzekli');
        if (isset($filters['active'])) {
            $query->whereNull('deactivated_at', not: ! $request->boolean('active'));
        }

        return $this->page($request, $query, ['veids_id', 'nosaukums', 'tips', 'transportlidzekli_count'], ['veids_id', 'nosaukums', 'tips']);
    }

    public function bookings(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'lifecycle' => [Rule::in(AdminRentals::STATES)],
            'issue' => [Rule::in(['finance', 'refund', 'conflict'])],
            'status' => [Rule::in(['apmaksata', 'neapmaksata'])],
            'persona_id' => ['integer', 'min:1'],
            'vehicle_id' => ['integer', 'min:1'],
            ...$this->dateRules(),
        ]);
        $query = $this->bookingsQuery($filters['lifecycle'] ?? null, summary: true);
        match ($filters['issue'] ?? null) {
            'conflict' => AdminRentals::conflicts($query),
            'finance', 'refund' => AdminRentals::failures($query, $filters['issue'] === 'refund'),
            default => null,
        };
        if (isset($filters['status'])) {
            $query->where('apmaksas_statuss', $filters['status']);
        }
        if (isset($filters['vehicle_id'])) {
            $query->where('transportlidzeklis_id', $filters['vehicle_id']);
        }
        if (isset($filters['persona_id'])) {
            $this->forParticipant($query, $filters['persona_id']);
        }
        $this->dateFilters($query, $filters, 'izveides_datums');

        return $this->page($request, $query, ['rezervacija_id', 'sakuma_laiks', 'beigu_laiks', 'kopa_summa', 'apmaksas_statuss', 'izveides_datums', 'lifecycle'],
            ['rezervacija_id', 'transportlidzeklis_id', 'transportlidzeklis.marka', 'transportlidzeklis.modelis',
                'klients.persona.vards', 'klients.persona.uzvards', 'maksajumi.rekins', 'ligums.numurs']);
    }

    public function booking(int $id): JsonResponse
    {
        $booking = $this->bookingsQuery()->with(['ligums', 'deposit', 'claim'])->findOrFail($id);
        $booking->showDepositStatus();
        $booking->append('reservation_status');
        foreach (['handover' => \App\Models\NodosanasAkts::class, 'return' => \App\Models\AtdosanasAkts::class] as $key => $model) {
            $act = $model::select('numurs', 'versija', 'statuss')->find($id);
            if ($act) {
                // Mirror ParakstsController. No access to drafts, photos or PDF bytes here.
                $booking->setAttribute($key, $act->toArray() + [
                    'downloadable' => $act->statuss === 'completed' && $booking->claim && $booking->apmaksas_statuss === 'apmaksata',
                ]);
            }
        }

        return response()->json($booking)->header('Cache-Control', 'private, no-store');
    }

    private function parties(): array
    {
        return [
            'rezervacija.klients:klients_id,persona_id',
            'rezervacija.klients.persona' => $this->person(),
            'rezervacija.transportlidzeklis:'.self::VEHICLE,
            'rezervacija.transportlidzeklis.sniedzejs:sniedzejs_id,persona_id',
            'rezervacija.transportlidzeklis.sniedzejs.persona' => $this->person(),
        ];
    }

    public function claims(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => [Rule::in([...Pretenzija::STATES, 'open', 'disputes', 'urgent'])],
            'kind' => [Rule::in(['request', 'legacy', 'no_show', 'cancellation'])],
            ...$this->dateRules(),
        ]);
        $query = Pretenzija::select('rezervacija_id', 'statuss', 'kind', 'priority_at', 'withdrawn_at', 'amount_cents', 'updated_at')
            ->with(['rezervacija:rezervacija_id,klients_id,transportlidzeklis_id,cancelled_at', ...$this->parties()]);
        if (isset($filters['status'])) {
            match ($filters['status']) {
                'open' => $query->where('statuss', '!=', 'completed'),
                'disputes' => $query->whereIn('statuss', AdminRentals::DISPUTES),
                'urgent' => AdminRentals::urgent($query),
                default => $query->where('statuss', $filters['status']),
            };
        }
        if (isset($filters['kind'])) {
            $query->where('kind', $filters['kind']);
        }
        if (! $request->filled('sort')) {
            $query->orderByRaw('CASE WHEN priority_at IS NULL THEN 1 ELSE 0 END')->orderBy('priority_at');
        }
        $this->dateFilters($query, $filters, 'updated_at');

        return $this->page($request, $query, ['rezervacija_id', 'kind', 'amount_cents', 'statuss', 'updated_at'],
            ['rezervacija_id', 'rezervacija.klients.persona.uzvards', 'rezervacija.transportlidzeklis.marka']);
    }

    public function deposits(Request $request): JsonResponse
    {
        $filters = $request->validate(['status' => [Rule::in(DrosibasNauda::STATES)], ...$this->dateRules()]);
        $query = DrosibasNauda::select('rezervacija_id', 'statuss', 'amount_cents', 'requested_cents', 'error_code', 'updated_at')
            ->with(['rezervacija:rezervacija_id,klients_id,transportlidzeklis_id', ...$this->parties()]);
        if (isset($filters['status'])) {
            $query->where('statuss', $filters['status']);
        }
        $this->dateFilters($query, $filters, 'updated_at');

        return $this->page($request, $query, ['rezervacija_id', 'amount_cents', 'statuss', 'updated_at'],
            ['rezervacija_id', 'stripe_refund_id', 'rezervacija.klients.persona.uzvards', 'rezervacija.transportlidzeklis.marka']);
    }

    public function deposit(int $id): JsonResponse
    {
        return response()->json(DrosibasNauda::with([
            ...$this->parties(), 'history', 'evidence:id,rezervacija_id,mime_type', 'rezervacija.claim',
            'rezervacija.maksajumi:maksajums_id,rezervacija_id,statuss,stripe_status,refund_status,is_test,summa',
            'rezervacija.maksajumi.refunds',
        ])->findOrFail($id))->header('Cache-Control', 'private, no-store');
    }

    public function payment(int $id): JsonResponse
    {
        return response()->json(Maksajums::with(['refunds', ...$this->parties()])->findOrFail($id))
            ->header('Cache-Control', 'private, no-store');
    }

    public function payments(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => [Rule::in(['gaida', 'apstiprinats', 'atteikts'])],
            'mode' => [Rule::in(['live', 'test', 'legacy'])],
            'refund' => [Rule::in(['pending', 'failed', 'partial', 'succeeded'])],
            'booking_id' => ['integer', 'min:1'],
            ...$this->dateRules(),
        ]);
        $query = Maksajums::query();
        if (isset($filters['mode'])) {
            $filters['mode'] === 'legacy' ? $query->whereNull('is_test') : $query->where('is_test', $filters['mode'] === 'test');
        }
        if (isset($filters['refund'])) {
            $query->where('refund_status', $filters['refund']);
        }
        if (isset($filters['status'])) {
            $query->where('statuss', $filters['status']);
        }
        if (isset($filters['booking_id'])) {
            $query->where('rezervacija_id', $filters['booking_id']);
        }
        // Use the same settlement date as the confirmed-payment charts.
        if (($filters['status'] ?? null) === 'apstiprinats') {
            $query->where(function ($q) use ($filters) {
                $q->where(function ($q) use ($filters) {
                    $q->whereNotNull('paid_at');
                    $this->dateFilters($q, $filters, 'paid_at');
                })->orWhere(function ($q) use ($filters) {
                    $q->whereNull('paid_at');
                    $this->dateFilters($q, $filters, 'created_at');
                });
            });
        } else {
            $this->dateFilters($query, $filters, 'created_at');
        }

        return $this->page($request, $query, ['maksajums_id', 'rezervacija_id', 'summa', 'statuss', 'created_at', 'paid_at', 'refund_status'],
            ['maksajums_id', 'rezervacija_id', 'rekins', 'tranzakcijas_numurs', 'stripe_intent_id']);
    }

    public function reviews(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'persona_id' => ['integer', 'min:1'],
            'vehicle_id' => ['integer', 'min:1'],
            'rating' => ['integer', 'between:1,5'],
            'hidden' => ['boolean'],
        ]);
        $query = $this->reviewsQuery();
        if (isset($filters['persona_id'])) {
            $query->whereHas('klients', fn ($query) => $query->where('persona_id', $filters['persona_id']));
        }
        if (isset($filters['vehicle_id'])) {
            $query->where('transportlidzeklis_id', $filters['vehicle_id']);
        }
        if (isset($filters['rating'])) {
            $query->where('vertejums', $filters['rating']);
        }
        if (isset($filters['hidden'])) {
            $query->whereNull('moderation_hidden_at', not: $request->boolean('hidden'));
        }

        return $this->page($request, $query, ['atsauksme_id', 'vertejums', 'datums'], ['atsauksme_id', 'komentars', 'klients.persona.uzvards', 'transportlidzeklis.marka']);
    }

    public function reports(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => [Rule::in([...Report::STATUSES, 'open'])],
            'target' => [Rule::in(Report::TARGETS)],
            'reason' => [Rule::in(Report::ALL_REASONS)],
            'persona_id' => ['integer', 'min:1'],
        ]);
        $query = $this->reportsQuery();
        if (isset($filters['status'])) {
            $query->whereIn('statuss', $filters['status'] === 'open' ? Report::OPEN : [$filters['status']]);
        }
        if (isset($filters['target'])) {
            $query->where('objekta_veids', $filters['target']);
        }
        if (isset($filters['reason'])) {
            $query->where('iemesls', $filters['reason']);
        }
        if (isset($filters['persona_id'])) {
            $this->reportsForUser($query, $filters['persona_id']);
        }

        return $this->page($request, $query, ['zinojums_id', 'statuss', 'created_at'], ['zinojums_id', 'objekta_id', 'apraksts', 'reporter.uzvards']);
    }

    public function report(Request $request, int $id): JsonResponse
    {
        $report = $this->reportsQuery()->findOrFail($id);
        $target = match ($report->objekta_veids) {
            'user' => $this->usersQuery()->find($report->objekta_id),
            'vehicle' => $this->vehiclesQuery()->find($report->objekta_id),
            'review' => $this->reviewsQuery()->find($report->objekta_id),
            'message' => $this->messageReportTarget($request->user(), $report),
        };

        return response()->json(['report' => $report, 'target' => $target]);
    }

    public function reportPhoto(Request $request, int $id): Response
    {
        $report = Report::where('objekta_veids', 'message')->findOrFail($id);
        $message = $this->reportedMessage($report);
        $photo = $message?->photo()->first();
        abort_unless($photo, 404);

        AdminChanges::record($request->user(), 'report_photo_viewed', 'report', $id, null, null, null);

        return $photo->privateResponse();
    }

    private function reportedMessage(Report $report): ?ChatMessage
    {
        return $report->message()->where('recipient_id', $report->persona_id)
            ->where('sender_id', '!=', $report->persona_id)->withPhoto()->first();
    }

    private function messageReportTarget(Persona $administrator, Report $report): ?array
    {
        $message = $this->reportedMessage($report);
        if (! $message) {
            return null;
        }

        $message->load(['sender:'.self::PERSON.',deleted_at', 'conversation:id,vehicle_id,vehicle_name,reservation_id']);
        AdminChanges::record($administrator, 'report_message_viewed', 'report', $report->getKey(), null, null, null);

        return [
            'body' => $message->body,
            'sent_at' => $message->created_at->toISOString(),
            'sender' => $message->sender,
            'vehicle_id' => $message->conversation->vehicle_id,
            'vehicle_name' => $message->conversation->vehicle_name,
            'reservation_id' => $message->conversation->reservation_id,
            'photo_url' => $message->photo_exists ? route('admin.reports.photo', ['id' => $report->getKey()], false) : null,
        ];
    }

    public function audit(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'target' => [Rule::in(['user', 'vehicle', 'review', 'category', 'report', 'deposit', 'claim', 'faq_category', 'faq_entry', 'content_page'])],
            'administrator_id' => ['integer', 'min:1'],
            'persona_id' => ['integer', 'min:1'],
            ...$this->dateRules(),
        ]);
        $query = $this->auditQuery();
        if (isset($filters['target'])) {
            $query->where('objekta_veids', $filters['target']);
        }
        if (isset($filters['administrator_id'])) {
            $query->where('administrators_id', $filters['administrator_id']);
        }
        if (isset($filters['persona_id'])) {
            $this->auditForUser($query, $filters['persona_id']);
        }
        $this->dateFilters($query, $filters, 'created_at');

        return $this->page($request, $query, ['darbiba_id', 'created_at', 'darbiba'], ['darbiba_id', 'objekta_id', 'iemesls', 'darbiba', 'objekta_veids', 'administrator.uzvards']);
    }

    private function page(Request $request, Builder $query, array $sort, array $search): JsonResponse
    {
        $data = $request->validate([
            'record' => ['integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => [Rule::in($sort)],
            'direction' => [Rule::in(['asc', 'desc'])],
            'per_page' => ['integer', 'between:1,100'],
            'page' => ['integer', 'between:1,100000'],
        ]);
        if (isset($data['record'])) {
            $query->whereKey($data['record']);
        }
        if (filled($data['q'] ?? null)) {
            foreach (preg_split('/\s+/u', $data['q'], 8, PREG_SPLIT_NO_EMPTY) ?: [] as $term) {
                $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $numeric = ctype_digit($term) && strlen($term) <= 18;
                $query->where(function (Builder $match) use ($search, $term, $pattern, $numeric) {
                    $match->whereRaw('1 = 0');
                    foreach ($search as $column) {
                        if ($dot = strrpos($column, '.')) {
                            $field = substr($column, $dot + 1);
                            $match->orWhereHas(substr($column, 0, $dot), fn ($q) => $q->whereRaw($field." LIKE ? ESCAPE '!'", [$pattern]));
                        } elseif (str_ends_with($column, '_id') && ! str_starts_with($column, 'stripe_')) {
                            if ($numeric) {
                                $match->orWhere($column, $term);
                            }
                        } else {
                            $match->orWhereRaw($column." LIKE ? ESCAPE '!'", [$pattern]);
                        }
                    }
                });
            }
        }
        $key = $query->getModel()->getKeyName();
        $column = $data['sort'] ?? $key;
        $query->orderBy($column, $data['direction'] ?? 'desc');
        if ($column !== $key) {
            $query->orderByDesc($key);
        }

        return response()->json($query->paginate($data['per_page'] ?? 25));
    }

    private function usersQuery(): Builder
    {
        return Persona::withTrashed()
            ->with('identity:identitates_verifikacija.persona_id,verifikacija_id,method,statuss,verified_at,is_demo,expires_at')
            ->select('persona_id', 'vards', 'uzvards', 'epasts', 'loma', 'created_at', 'deleted_at', 'email_verified_at', 'profile_completed')
            ->selectRaw('email_verified_at as verified_at, deleted_at as removed_at, profile_completed as completed')
            ->withCasts(['verified_at' => 'datetime', 'removed_at' => 'datetime', 'completed' => 'boolean'])
            ->withCount(['restrictions as active_restrictions' => fn ($query) => $query->active()])
            ->withExists(['restrictions as blocked' => fn ($query) => $query->blocking()]);
    }

    private function vehiclesQuery(): Builder
    {
        return Transportlidzeklis::where('statuss', '!=', Transportlidzeklis::DRAFT)
            ->with(['discounts', 'veids', 'sniedzejs:sniedzejs_id,persona_id', 'sniedzejs.persona' => $this->person()])
            ->withExists(['sniedzejs as owner_blocked' => fn ($query) => $query
                ->whereHas('persona.restrictions', fn ($query) => $query->blocking())])
            ->withAvg(['atsauksmes as videjais_vertejums' => fn ($query) => $query->visible()], 'vertejums');
    }

    private function bookingsQuery(?string $state = null, bool $summary = false): Builder
    {
        $columns = $summary ? ['rezervacija_id', 'transportlidzeklis_id', 'klients_id', 'transporta_snapshot',
            'sakuma_laiks', 'beigu_laiks', 'kopa_summa', 'apmaksas_statuss', 'izveides_datums'] : ['rezervacija.*'];

        return AdminRentals::lifecycle(Rezervacija::select($columns), $state)->with([
            'klients:klients_id,persona_id', 'klients.persona' => $this->person(),
            'transportlidzeklis:'.self::VEHICLE,
            'transportlidzeklis.sniedzejs:sniedzejs_id,persona_id',
            'transportlidzeklis.sniedzejs.persona' => $this->person(),
            'maksajumi:maksajums_id,rezervacija_id,rekins,statuss,summa,is_test,refund_status,paid_at',
        ]);
    }

    private function reviewsQuery(): Builder
    {
        return Atsauksme::with(['klients:klients_id,persona_id', 'klients.persona' => $this->person(), 'transportlidzeklis:'.self::VEHICLE]);
    }

    private function reportsQuery(): Builder
    {
        return Report::with('reporter:'.self::PERSON);
    }

    private function auditQuery(): Builder
    {
        return AdministratoraDarbiba::with('administrator:'.self::PERSON);
    }

    private function person(): \Closure
    {
        return fn ($query) => $query->withTrashed()->select(explode(',', self::PERSON));
    }

    private function forParticipant(Builder $query, int $id): Builder
    {
        return $query->where(fn ($query) => $query
            ->whereHas('klients', fn ($query) => $query->where('persona_id', $id))
            ->orWhereHas('transportlidzeklis.sniedzejs', fn ($query) => $query->where('persona_id', $id)));
    }

    private function reportsForUser(Builder $query, int $id): Builder
    {
        return $query->where(fn ($query) => $query->where('persona_id', $id)
            ->orWhere(fn ($query) => $query->where('objekta_veids', 'user')->where('objekta_id', $id))
            ->orWhere(fn ($query) => $query->where('objekta_veids', 'message')
                ->whereHas('message', fn ($message) => $message->where('sender_id', $id))));
    }

    private function auditForUser(Builder $query, int $id): Builder
    {
        return $query->where(fn ($query) => $query->where('administrators_id', $id)
            ->orWhere(fn ($query) => $query->where('objekta_veids', 'user')->where('objekta_id', $id)));
    }

    private function dateRules(): array
    {
        return ['from' => ['date_format:Y-m-d'], 'to' => ['date_format:Y-m-d']];
    }

    private function dateFilters(Builder $query, array $filters, string $column): void
    {
        if (isset($filters['from'], $filters['to']) && $filters['from'] > $filters['to']) {
            throw ValidationException::withMessages(['to' => __('admin.invalid_date_range')]);
        }
        if (isset($filters['from'])) {
            $query->where($column, '>=', \Carbon\CarbonImmutable::parse($filters['from'], RentalPricing::ZONE)->utc());
        }
        if (isset($filters['to'])) {
            $query->where($column, '<', \Carbon\CarbonImmutable::parse($filters['to'], RentalPricing::ZONE)->addDay()->utc());
        }
    }
}
