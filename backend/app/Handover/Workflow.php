<?php

namespace App\Handover;

use App\Contracts\RentalAgreement;
use App\Models\AtdosanasAkts;
use App\Models\NodosanasAkts;
use App\Models\ParakstisanasSesija;
use App\Models\Persona;
use App\Signing\InspectionDocument;
use App\Signing\ReturnDocument;
use App\Support\AccountRestrictions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class Workflow
{
    public static function change(Request $request, int $id): void
    {
        DB::transaction(function () use ($request, $id) {
            $actor = Persona::lockForUpdate()->findOrFail($request->user()->getKey());
            AccountRestrictions::assertCurrent($request->user(), $actor);
            AccountRestrictions::assertUnblocked($actor);
            abort_unless($actor->profile_completed && $actor->hasVerifiedEmail(), 403);
            $doc = InspectionDocument::forRequest($request)::load($id, lock: true);
            $return = $doc instanceof ReturnDocument;
            $role = $doc->role($actor);
            abort_unless($role, 404);
            $doc->guardWindow();
            $contract = RentalAgreement::snapshot($doc->rental->agreement);
            $source = $return ? $doc->baseline() : null;
            $schema = $source['schema'] ?? Inspection::schema($contract['facts']['vehicle']);
            $validate = fn ($fields, $owner, $final) => $return
                ? ReturnInspection::validate($fields, $source, $owner, $final, $contract)
                : Inspection::validate($fields, $schema, $owner, $final);
            $owner = $role === 'iznomatajs';
            $act = $doc->act;
            $request->validate(['revision' => 'required|integer|min:0', 'action' => 'required|string']);
            abort_unless($request->integer('revision') === ($act?->redakcija ?? 0), 409);
            $action = $request->input('action');
            $status = $act?->statuss ?? 'waiting';
            $editing = $owner ? in_array($status, ['waiting', 'draft', 'corrections'], true) : $status === 'review';
            $allowed = match ($action) {
                'save', 'upload', 'remove' => $editing,
                'receive' => $return && $editing && $owner && ! $doc->rental->booking->returned_at,
                'submit' => $editing && $owner && (! $return || $doc->rental->booking->returned_at),
                'approve', 'reject' => $editing && ! $owner,
                'revise' => $status === 'signing' || ($owner && $status === 'review'),
                default => false,
            };
            abort_unless($allowed, 409);

            if (! $act) {
                $model = $return ? AtdosanasAkts::class : NodosanasAkts::class;
                $act = $model::forceCreate([
                    'rezervacija_id' => $id, 'numurs' => sprintf($return ? 'ER-AA-%08d' : 'ER-NA-%08d', $id),
                    'versija' => 1, 'redakcija' => 0, 'statuss' => 'draft',
                    'apskate' => ['owner' => [], 'client' => [], 'photos' => [], 'early' => false],
                ]);
            }
            $data = $act->apskate;
            $changes = [];
            if ($action === 'receive') {
                self::input($request, []);
                $changes['received'] = $doc->receive();
            } elseif (in_array($action, ['upload', 'remove'], true)) {
                $changes = self::photo($act, $data, $role, $request, $schema);
            } elseif (in_array($action, ['reject', 'revise'], true)) {
                $changes = self::input($request, ['reason' => 'required|string|max:1000']);
                if ($status === 'signing') {
                    $data = $doc->frozen()->snapshot()['inspection'];
                    // Invalidate all outstanding challenges and proofs. Existing signatures
                    // remain part of the old version's history and never carry forward.
                    foreach (ParakstisanasSesija::where($doc->version())->where('statuss', 'pending')->lockForUpdate()->get() as $session) {
                        $session->finish('cancelled');
                    }
                    $act->versija++;
                }
                $data['early'] = false;
                $act->statuss = 'corrections';
            } else {
                $final = $action !== 'save';
                $input = self::input($request, ['fields' => 'present|array'] + ($final && ! $return ? ['early' => 'required|boolean'] : []));
                $key = $owner ? 'owner' : 'client';
                $data[$key] = $validate($input['fields'], $owner, $final);
                $changes[$key] = $data[$key];
                if ($final) {
                    $early = ! $return && $doc->early();
                    abort_if($early && ($input['early'] !== true || (! $owner && ! $data['early'])), 422);
                    $changes['early'] = $data['early'] = $early;
                    $act->statuss = $owner ? 'review' : 'signing';
                    if (! $owner) {
                        $validate($data['owner'], true, true);
                        self::freeze($act, $return
                            ? ReturnPdf::snapshot($doc, $contract, $data)
                            : HandoverPdf::snapshot($doc->rental, $act, $contract, $data));
                    }
                }
            }

            $act->apskate = $data;
            $act->record($role, $actor->getKey(), $action, $changes);
        }, 3);
    }

    private static function input(Request $request, array $rules): array
    {
        abort_if(array_diff_key($request->all(), $rules + ['revision' => true, 'action' => true]), 422);

        return $request->validate($rules);
    }

    private static function freeze(NodosanasAkts $act, array $snapshot): void
    {
        $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $hash = hash('sha256', $json);
        $pdf = $act instanceof AtdosanasAkts ? ReturnPdf::render($act, $snapshot) : HandoverPdf::render($act, $snapshot);
        $act->versijas()->forceCreate([
            'versija' => $act->versija, 'saturs' => $json, 'sha256' => $hash,
            'pdf' => $hash."\n".$pdf, 'pdf_sha256' => hash('sha256', $pdf),
        ]);
    }

    private static function photo(NodosanasAkts $act, array &$data, string $role, Request $request, array $schema): array
    {
        $upload = $request->input('action') === 'upload';
        $input = self::input($request, $upload ? [
            'id' => 'nullable|integer|min:1',
            'file' => 'bail|required|file|max:2048|mimetypes:image/jpeg,image/png,image/webp|image',
            'category' => ['required', 'string', Rule::in($schema['categories'])],
            'location' => 'required_if:category,damage|nullable|string|max:120',
            'description' => 'required_if:category,damage|nullable|string|max:350',
        ] : ['id' => 'required|integer|min:1']);
        $photos = collect($data['photos']);
        $changes = [];
        if (isset($input['id'])) {
            $id = (int) $input['id'];
            $old = $photos->firstWhere('id', $id);
            abort_unless($old && $old['role'] === $role, 404);
            $photos = $photos->where('id', '!=', $id);
            Photos::discard($act, $id);
            $changes['removed'] = $id;
        }
        if ($upload) {
            abort_if($photos->where('role', $role)->count() >= ($role === 'iznomatajs' ? 12 : 8), 422);
            $changes['added'] = Photos::add($act, $input['file'], [
                'role' => $role, 'category' => $input['category'],
                'location' => $input['location'] ?? null, 'description' => $input['description'] ?? null,
            ]);
            $photos->push($changes['added']);
        }
        $data['photos'] = $photos->values()->all();

        return $changes;
    }
}
