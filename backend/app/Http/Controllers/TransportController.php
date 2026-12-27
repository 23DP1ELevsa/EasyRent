<?php

namespace App\Http\Controllers;

use App\Models\Atsauksme;
use App\Models\PakalpojumuSniedzejs;
use App\Models\ParkapumaZinojums;
use App\Models\LietotajaIerobezojums as Restriction;
use App\Models\TransportliedzieklsVeids;
use App\Support\AccountRestrictions;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Models\TransportlidzeklaFoto;
use App\Models\Transportlidzeklis;
use App\Support\DrivingLicence;
use App\Support\RentalAvailability;
use App\Support\RentalSettings;
use App\Support\Deductible;
use App\Support\DepositSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TransportController extends Controller
{
    private const PUBLIC_PROVIDER = [
        'sniedzejs_id', 'persona_id', 'iela', 'majas_numurs', 'dzivokla_numurs',
        'pilseta', 'pasta_indekss', 'latitude', 'longitude',
    ];

    private const PUBLIC_CONTACT = ['persona_id', 'vards', 'uzvards', 'kontakttalrunis'];

    public function index(Request $request)
    {
        $params = $request->query();
        $filters = validator($params, [
            'view' => ['sometimes', 'string', Rule::in(['list', 'map', 'availability'])],
            'include_periods' => ['sometimes', 'boolean'],
            'veids_id' => ['sometimes', 'integer', 'min:1'],
            'sniedzejs_id' => ['sometimes', 'integer', 'min:1'],
            'statuss' => ['sometimes', 'string', Rule::in([Transportlidzeklis::PUBLISHED, Transportlidzeklis::UNPUBLISHED])],
            'min_cena' => ['sometimes', 'numeric', 'min:0', 'max:99999999.99'],
            'max_cena' => ['sometimes', 'numeric', 'min:0', 'max:99999999.99',
                Rule::when(array_key_exists('min_cena', $params), 'gte:min_cena')],
            'licence_categories' => ['sometimes', 'array', 'list', 'max:'.count(DrivingLicence::CATEGORIES)],
            'licence_categories.*' => ['required', 'string', Rule::in(DrivingLicence::CATEGORIES)],
        ], DrivingLicence::messages('licence_categories.*'))->validate();

        $view = $filters['view'] ?? 'list';
        $map = $view === 'map';
        $idsOnly = $view === 'availability';
        $period = RentalAvailability::period($request, optional: ! $idsOnly);
        $now = CarbonImmutable::now()->startOfSecond();
        $query = $idsOnly
            ? Transportlidzeklis::listed()->select('transportlidzeklis_id', 'blocked_dates')
            : $this->catalog($map, $now, (bool) ($filters['include_periods'] ?? true));
        $user = $request->user('sanctum');
        $providerId = $filters['sniedzejs_id'] ?? null;
        if ($period || $view !== 'list' || $providerId === null
            || (int) $providerId !== $user?->pakalpojumuSniedzejs?->getKey()) {
            $query->published();
        }

        foreach (['veids_id', 'sniedzejs_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['statuss'])) {
            $filters['statuss'] === Transportlidzeklis::PUBLISHED
                ? $query->published() : $query->where('statuss', Transportlidzeklis::UNPUBLISHED);
        }
        if (isset($filters['min_cena'])) {
            $query->where('dienas_nomas_cena', '>=', $filters['min_cena']);
        }
        if (isset($filters['max_cena'])) {
            $query->where('dienas_nomas_cena', '<=', $filters['max_cena']);
        }
        if (!empty($filters['licence_categories'])) {
            $query->whereIn(DrivingLicence::FIELD, $filters['licence_categories']);
        }

        if ($period && $period[0] < RentalAvailability::earliestPickup($now)) {
            $query->limit(0);
        } elseif ($period) {
            RentalAvailability::withoutConflicts($query, ...$period);
        }
        $viewer = $user?->getKey();
        $vehicles = $query->get();
        if ($period) {
            $vehicles = $vehicles->reject(fn ($vehicle) => RentalAvailability::hasBlockedDates($vehicle, ...$period))->values();
        }

        $result = match ($view) {
            'availability' => $vehicles->modelKeys(),
            'map' => $this->mapCatalog($vehicles, $viewer, $now),
            default => $vehicles->each(fn ($vehicle) => $this->exposePublicVehicle($vehicle, $viewer, $now)),
        };

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    private function catalog(bool $map, CarbonImmutable $now, bool $includePeriods = true)
    {
        $query = Transportlidzeklis::listed();
        if ($map) {
            $query->select([
                'transportlidzeklis_id', 'sniedzejs_id', 'veids_id', 'marka', 'modelis', 'atrumkarba', 'degvielas_veids',
                'dienas_nomas_cena', 'statuss', 'registracijas_numurs', 'vaditaja_apliecibas_kategorija',
                'hourly_rental_enabled', 'hourly_price', 'max_hourly_duration', 'daily_pricing_type', 'daily_return_time',
                'discounts_enabled', 'deposit_cents', 'deposit_terms', 'deductible_cents', 'papildu_tarifi', 'blocked_dates',
            ])->with([
                'discounts:transportlidzeklis_id,minimum_hours,unit,percent',
                'veids:veids_id,nosaukums,tips',
            ]);
        } else {
            $query->with(['discounts', 'veids']);
        }

        return RentalAvailability::withCurrentOccupancy($query->withPhotoSummary(), $now)
            ->with($this->publicProviderRelations())
            ->when($includePeriods, fn ($query) => $query->with(['rezervacijas' => $this->availability()]))
            ->withAvg(['atsauksmes as videjais_vertejums' => fn ($query) => $query->visible()], 'vertejums')
            ->withCount(['atsauksmes as atsauksmju_skaits' => fn ($query) => $query->visible()]);
    }

    private function mapCatalog(\Illuminate\Database\Eloquent\Collection $vehicles, ?int $viewer, CarbonImmutable $now): array
    {
        $providers = [];
        $types = [];
        foreach ($vehicles as $vehicle) {
            $this->exposePublicVehicle($vehicle, $viewer, $now, includeLocation: false);
            $provider = $vehicle->sniedzejs;
            if ($provider) {
                $providers[$provider->getKey()] ??= [
                    'sniedzejs_id' => $provider->getKey(),
                    'persona' => $provider->persona,
                    'pickup_location' => $provider->publicPickupLocation(),
                ];
            }
            if ($vehicle->veids) {
                $types[$vehicle->veids_id] ??= $vehicle->veids;
            }

            $vehicle->unsetRelation('sniedzejs')->unsetRelation('veids');
        }

        return ['vehicles' => $vehicles, 'providers' => (object) $providers, 'types' => (object) $types];
    }

    private function clientId(Request $request): int
    {
        $user = $request->user();
        abort_unless($user->loma === 'klients' && $user->klients, 403);

        return $user->klients->getKey();
    }

    public function favorites(Request $request)
    {
        $client = $this->clientId($request);
        $request->validate(['page' => 'sometimes|integer|min:1|max:1000000']);
        $saved = DB::table('izlase')->select('transportlidzeklis_id')->where('klients_id', $client);

        if (!$request->has('page')) {
            $result = Transportlidzeklis::listed()->published()->whereIn('transportlidzeklis_id', $saved)->pluck('transportlidzeklis_id');
        } else {
            $now = CarbonImmutable::now()->startOfSecond();
            $result = $this->catalog(false, $now)->published()->whereIn('transportlidzeklis_id', $saved)
                ->orderByDesc('transportlidzeklis_id')->paginate(12);
            $viewer = $request->user()->getKey();
            $result->getCollection()->each(fn ($vehicle) => $this->exposePublicVehicle($vehicle, $viewer, $now));
        }

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function addFavorite(Request $request, int $id)
    {
        $client = $this->clientId($request);
        DB::transaction(function () use ($client, $id) {
            Transportlidzeklis::listed()->published()->lockForUpdate()->findOrFail($id);
            DB::table('izlase')->upsert(
                [['klients_id' => $client, 'transportlidzeklis_id' => $id]],
                ['klients_id', 'transportlidzeklis_id'], ['transportlidzeklis_id']
            );
        }, 3);

        return response()->noContent();
    }

    public function removeFavorite(Request $request, int $id)
    {
        DB::table('izlase')->where('klients_id', $this->clientId($request))
            ->where('transportlidzeklis_id', $id)->delete();

        return response()->noContent();
    }

    public function show(Request $request, int $id)
    {
        $now = CarbonImmutable::now()->startOfSecond();
        $transport = RentalAvailability::withCurrentOccupancy(Transportlidzeklis::listed()->published()->withPhotoSummary(), $now)->with([
            'discounts',
            ...$this->publicProviderRelations(),
            'veids',
            'rezervacijas' => $this->availability(),
            'atsauksmes' => fn ($query) => $query->visible()->with(Atsauksme::PUBLIC_AUTHOR_RELATIONS),
        ])
            ->withAvg(['atsauksmes as videjais_vertejums' => fn ($query) => $query->visible()], 'vertejums')
            ->withCount(['atsauksmes as atsauksmju_skaits' => fn ($query) => $query->visible()])
            ->find($id);
        
        if (!$transport) {
            return response()->json(['error' => __('app.notFound')], 404)->header('Cache-Control', 'no-store');
        }

        $this->exposePublicVehicle($transport, $request->user('sanctum')?->getKey(), $now);

        return response()->json($transport)->header('Cache-Control', 'no-store');
    }

    private function exposePublicVehicle(Transportlidzeklis $transport, ?int $viewer, CarbonImmutable $now, bool $includeLocation = true): void
    {
        RentalAvailability::exposeCurrent($transport, $now);
        // The catalogue needs time windows only, without reservation IDs or payment state.
        ($transport->getRelations()['rezervacijas'] ?? null)?->each(function (Rezervacija $period) {
            if ($period->faktiskais_sakums) {
                $period->sakuma_laiks = $period->faktiskais_sakums->min($period->sakuma_laiks);
                $period->beigu_laiks = $period->occupiedUntil();
            }
            $period->setVisible(['sakuma_laiks', 'beigu_laiks']);
        });
        $photo = $transport->primaryPhoto;
        $transport->setAttribute('primary_photo_url', $transport->statuss === 'neaktivs' ? null : $photo?->publicUrl());
        $transport->unsetRelation('primaryPhoto');

        $provider = $transport->sniedzejs;
        if ($viewer === null || $viewer !== $provider?->persona_id) {
            $transport->makeHidden('registracijas_numurs');
            if (! $transport->discounts_enabled) {
                $transport->unsetRelation('discounts');
            }
        }
        if (! $includeLocation) {
            return;
        }

        if (!$provider) {
            $transport->makeHidden('adrese');

            return;
        }
        $location = $provider->publicPickupLocation();

        $transport->setAttribute('pickup_location', $location);
        $transport->setAttribute('adrese', implode(', ', array_filter([$location['address'], $location['city']])));
        $provider->setAttribute('iela', $provider->publicStreet());
        $provider->makeHidden('dzivokla_numurs');
    }

    private function publicProviderRelations(): array
    {
        return [
            'sniedzejs:'.implode(',', self::PUBLIC_PROVIDER),
            'sniedzejs.persona:'.implode(',', self::PUBLIC_CONTACT),
        ];
    }

    public function store(Request $request)
    {
        return DB::transaction(fn () => $this->storeForProvider($request), 3);
    }

    private function storeForProvider(Request $request)
    {
        $provider = $this->resolveAuthorizedProvider($request);
        if ($provider instanceof \Illuminate\Http\JsonResponse) {
            return $provider;
        }

        AccountRestrictions::assertAllowed($request->user(), Restriction::LISTING);
        $data = $request->validate([
            'veids_id' => ['required', 'integer', 'exists:transportlidzekla_veids,veids_id'],
            'marka' => ['required', 'string', 'max:50'],
            'modelis' => ['required', 'string', 'max:50'],
            'atrumkarba' => ['required', 'in:Automāts,Mehānika,-'],
            'degvielas_veids' => ['required', 'in:Benzīns,Dīzelis,Elektro,-'],
            'statuss' => ['required', Rule::in([Transportlidzeklis::PUBLISHED, Transportlidzeklis::UNPUBLISHED])],
            'registracijas_numurs' => ['required', 'string', 'max:20', 'unique:transportlidzeklis,registracijas_numurs'],
            DrivingLicence::FIELD => ['required', 'string', Rule::in(DrivingLicence::CATEGORIES)],
            'primary_photo_index' => ['sometimes', 'required', 'integer', 'min:0', 'max:'.(TransportlidzeklaFoto::LIMIT - 1)],
        ] + TransportlidzeklaFoto::uploadRules(), DrivingLicence::messages() + TransportlidzeklaFoto::uploadMessages() + [
            'primary_photo_index.*' => __('vehicle.primary_invalid'),
        ]);

        $data += RentalSettings::validated($request);
        $data += DepositSettings::validated($request);
        $data += Deductible::validated($request);
        $data += $this->contractRates($request);
        $photos = $data['photos'];
        $primaryIndex = (int) ($data['primary_photo_index'] ?? 0);
        if (! isset($photos[$primaryIndex])) {
            throw ValidationException::withMessages(['primary_photo_index' => __('vehicle.primary_invalid')]);
        }
        unset($data['photos'], $data['primary_photo_index']);

        $this->requireActiveCategory($data['veids_id']);
        $data['sniedzejs_id'] = $provider->sniedzejs_id;
        $data['adrese'] = $this->buildProviderAddress($provider);

        $transport = Transportlidzeklis::create($data);
        RentalSettings::saveDiscounts($request, $transport);
        foreach ($photos as $index => $file) {
            $photo = $transport->photos()->make(TransportlidzeklaFoto::attributesFromUpload($file));
            $photo->position = $index === $primaryIndex ? 0 : 1;
            if (! $photo->save()) {
                throw ValidationException::withMessages(['photos' => __('vehicle.photo_save_failed')]);
            }
        }

        return response()->json($transport->load(['discounts', 'sniedzejs.persona', 'veids']), 201);
    }

    public function update(Request $request, $id)
    {
        return DB::transaction(fn () => $this->updateForProvider($request, $id), 3);
    }

    private function updateForProvider(Request $request, $id)
    {
        $provider = $this->resolveAuthorizedProvider($request);
        if ($provider instanceof \Illuminate\Http\JsonResponse) {
            return $provider;
        }

        $transport = Transportlidzeklis::whereNull('archived_at')->lockForUpdate()->find($id);

        if (!$transport) {
            return response()->json(['error' => __('app.notFound')], 404);
        }

        $data = $request->validate([
            'veids_id' => ['sometimes', 'integer', 'exists:transportlidzekla_veids,veids_id'],
            'marka' => ['sometimes', 'string', 'max:50'],
            'modelis' => ['sometimes', 'string', 'max:50'],
            'atrumkarba' => ['sometimes', 'in:Automāts,Mehānika,-'],
            'degvielas_veids' => ['sometimes', 'in:Benzīns,Dīzelis,Elektro,-'],
            'statuss' => ['sometimes', Rule::in([Transportlidzeklis::PUBLISHED, Transportlidzeklis::UNPUBLISHED])],
            'registracijas_numurs' => ['sometimes', 'string', 'max:20', 'unique:transportlidzeklis,registracijas_numurs,' . $transport->transportlidzeklis_id . ',transportlidzeklis_id'],
            DrivingLicence::FIELD => ['sometimes', 'required', 'string', Rule::in(DrivingLicence::CATEGORIES)],
        ], DrivingLicence::messages());

        if ((int) $provider->sniedzejs_id !== (int) $transport->sniedzejs_id) {
            return response()->json(['message' => __('app.vehicleEditForbidden')], 403);
        }

        if ($request->hasAny(['marka', 'modelis', 'atrumkarba', 'degvielas_veids', 'dienas_nomas_cena', 'statuss', 'veids_id', 'registracijas_numurs'])) {
            $data['adrese'] = $this->buildProviderAddress($provider);
        }

        $publishing = ! $transport->isPublished() && ($data['statuss'] ?? null) === Transportlidzeklis::PUBLISHED;
        if ($publishing) {
            AccountRestrictions::assertAllowed($request->user(), Restriction::LISTING);
        }
        if ($publishing || (isset($data['veids_id']) && (int) $data['veids_id'] !== (int) $transport->veids_id)) {
            $this->requireActiveCategory($data['veids_id'] ?? $transport->veids_id);
        }

        if ($publishing) {
            $errors = [];
            if (($data[DrivingLicence::FIELD] ?? $transport->{DrivingLicence::FIELD}) === null) {
                $errors[DrivingLicence::FIELD] = __('vehicle.licence_required');
            }
            if (! $transport->photos()->exists()) {
                $errors['photos'] = __('vehicle.photo_required');
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        $data += RentalSettings::validated($request, $transport);
        $data += DepositSettings::validated($request);
        $data += Deductible::validated($request);
        $data += $this->contractRates($request);
        $transport->update($data);
        RentalSettings::saveDiscounts($request, $transport);

        return response()->json($transport->load(['discounts', 'sniedzejs.persona', 'veids', 'rezervacijas' => $this->availability()]));
    }

    private function contractRates(Request $request): array
    {
        return $request->validate([
            'papildu_tarifi' => ['sometimes', 'nullable', 'array:late,fuel,charge'],
            'papildu_tarifi.*' => ['nullable', 'numeric', 'gt:0', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/D'],
        ], [
            'papildu_tarifi.*' => __('vehicle.contract_rate'),
            'papildu_tarifi.*.*' => __('vehicle.contract_rate'),
        ]);
    }

    public function destroy(Request $request, $id)
    {
        return DB::transaction(fn () => $this->destroyForProvider($request, $id), 3);
    }

    private function destroyForProvider(Request $request, $id)
    {
        $provider = $this->resolveAuthorizedProvider($request);
        if ($provider instanceof \Illuminate\Http\JsonResponse) {
            return $provider;
        }

        $transport = Transportlidzeklis::whereNull('archived_at')->lockForUpdate()->find($id);

        if (!$transport) {
            return response()->json(['error' => __('app.notFound')], 404);
        }

        if ((int) $provider->sniedzejs_id !== (int) $transport->sniedzejs_id) {
            return response()->json(['message' => __('app.vehicleDeleteForbidden')], 403);
        }

        $hasActiveReservations = Rezervacija::where('transportlidzeklis_id', $transport->transportlidzeklis_id)
            ->blocking()->outstanding()
            ->exists();

        if ($hasActiveReservations) {
            return response()->json([
                'message' => __('app.vehicleHasBooking'),
            ], 409);
        }

        if ($transport->moderation_hidden_at || $transport->rezervacijas()->exists() || $transport->atsauksmes()->exists()
            || ParkapumaZinojums::where('objekta_veids', 'vehicle')->where('objekta_id', $id)->lockForUpdate()->first(['zinojums_id'])) {
            $transport->forceFill(['archived_at' => now(), 'statuss' => 'neaktivs'])->save();
        } else {
            $transport->delete();
        }

        return response()->json(['message' => __('app.vehicleDeleted')]);
    }

    private function requireActiveCategory(int $id): void
    {
        $category = TransportliedzieklsVeids::whereKey($id)->lockForUpdate()->firstOrFail();
        if ($category->deactivated_at !== null) {
            throw ValidationException::withMessages(['veids_id' => __('admin.inactive_category')]);
        }
    }

    private function availability(): \Closure
    {
        return fn ($query) => $query->blocking()->occupiedAfter(now())
            ->select('transportlidzeklis_id', 'sakuma_laiks', 'beigu_laiks', 'faktiskais_sakums', 'returned_at');
    }

    private function buildProviderAddress(PakalpojumuSniedzejs $provider): string
    {
        $street = trim((string) ($provider->iela ?? ''));
        $houseNo = trim((string) ($provider->majas_numurs ?? ''));
        $apartmentNo = trim((string) ($provider->dzivokla_numurs ?? ''));
        $city = trim((string) ($provider->pilseta ?? ''));

        if ($street === '' || $houseNo === '' || $city === '') {
            throw ValidationException::withMessages([
                'adrese' => [__('app.vehicleAddressRequired')],
            ]);
        }

        $addressLine = $street . ' ' . $houseNo;
        if ($apartmentNo !== '') {
            $addressLine .= '-' . $apartmentNo;
        }

        return $addressLine . ', ' . $city;
    }

    private function resolveAuthorizedProvider(Request $request): PakalpojumuSniedzejs|\Illuminate\Http\JsonResponse
    {
        $persona = Persona::whereKey($request->user()->getKey())->lockForUpdate()->first();

        if (!$persona) {
            return response()->json(['message' => __('app.authenticationRequired')], 401);
        }

        if ($persona->loma !== 'pakalpojumu_sniedzejs' || !$persona->pakalpojumuSniedzejs) {
            return response()->json(['message' => __('app.providerOnly')], 403);
        }

        AccountRestrictions::assertUnblocked($persona);
        AccountRestrictions::assertCurrent($request->user(), $persona);

        return $persona->pakalpojumuSniedzejs;
    }
}
