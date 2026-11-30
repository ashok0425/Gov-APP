<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\OfficeRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * The office registers of the Nepal Connect design that had no screen:
 * letters in and out, documents and agreements, the work plan, and document
 * writing. One page each in the design (figures, the new-record form, the
 * records with search, filters and CSV), one controller for all four: the
 * register's fields and statuses come from OfficeRecord::MODULES.
 */
class OfficeRecordController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = $this->module($request);
            $this->needs($this->permissionGroup);

            return $next($request);
        });
    }

    /** The register: the route's {module}, or the record's own. */
    protected function module(Request $request)
    {
        $record = $request->route('record');
        $module = $record instanceof OfficeRecord ? $record->module : $request->route('module');
        abort_unless(array_key_exists((string) $module, OfficeRecord::MODULES), 404);

        return $module;
    }

    public function page(Request $request, $module)
    {
        $this->allow('view');
        $config = OfficeRecord::MODULES[$module];
        $records = OfficeRecord::ofModule($module)->latest('date')->latest('id')->limit(1000)->get();
        $user = Auth::user();

        return view('accounts.office-records.index', [
            'module' => $module,
            'config' => $config,
            'records' => $records->map(fn ($r) => $this->recordData($r))->values(),
            'programs' => $this->programs(),
            'budgetsUrl' => $module === 'plans' && Office::uses('budgets') && $user->can('budgets:view') ? route('accounts.budgets.index') : null,
            'can' => [
                'create' => $user->can("{$module}:create"),
                'edit' => $user->can("{$module}:edit"),
                'delete' => $user->can("{$module}:delete"),
            ],
        ]);
    }

    public function store(Request $request, $module)
    {
        $this->allow('create');
        $data = $this->validated($request, $module);

        $record = DB::transaction(function () use ($module, $data, $request) {
            $config = OfficeRecord::MODULES[$module];
            $record = new OfficeRecord($data + ['module' => $module, 'created_by' => Auth::id()]);
            $record->status = array_key_first($config['statuses']);
            if ($config['number']) {
                [$record->sequence, $record->number] = OfficeRecord::nextNumber($module, $record->kind, $record->date ?? today());
            }
            $record->data = $this->files($request, $data['data'] ?? []);
            $record->save();

            return $record;
        });

        return $this->back($module, __(':name saved', ['name' => $record->number ? $record->number.' '.$record->title : $record->title]), $request->input('after') === 'new');
    }

    public function update(Request $request, OfficeRecord $record)
    {
        $this->allow('edit');
        $data = $this->validated($request, $record->module);
        $data['data'] = $this->files($request, array_merge($record->data ?? [], $data['data'] ?? []), $request->input('remove_files', []));
        $record->update($data);

        return $this->back($record->module, __(':name saved', ['name' => $record->title]));
    }

    /** Moves a record along its statuses (pending → completed...). */
    public function status(Request $request, OfficeRecord $record)
    {
        $this->allow('edit');
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(OfficeRecord::MODULES[$record->module]['statuses']))]]);
        $record->update($data);

        return $this->back($record->module, __(':name saved', ['name' => $record->title]));
    }

    public function destroy(OfficeRecord $record)
    {
        $this->allow('delete');
        foreach ($record->data['files'] ?? [] as $file) {
            Storage::disk('public')->delete($file['path']);
        }
        $record->delete();

        return $this->back($record->module, __(':name deleted', ['name' => $record->title]));
    }

    /** A record printed: on the office's letterhead for written letters, as a plain sheet otherwise. */
    public function print(OfficeRecord $record)
    {
        $this->allow('view');

        return view('accounts.office-records.print', [
            'record' => $record,
            'config' => OfficeRecord::MODULES[$record->module],
            'settings' => InvoiceSetting::current(),
        ]);
    }

    // ------------------------------------------------------------------

    protected function back($module, $message, $new = false)
    {
        return redirect()->route("accounts.{$module}.index", $new ? ['new' => 1] : [])->with(['alert-type' => 'success', 'message' => $message]);
    }

    protected function validated(Request $request, $module)
    {
        $config = OfficeRecord::MODULES[$module];
        $rules = [];
        foreach ($config['fields'] as $field => [, , $type, $required]) {
            $base = [$required ? 'required' : 'nullable'];
            $rules[$field] = match ($type) {
                'date' => [...$base, 'date'],
                'money' => [...$base, 'numeric', 'min:0'],
                'percent' => [...$base, 'integer', 'min:0', 'max:100'],
                'kind' => [...$base, Rule::in(array_keys($config['kinds'] ?? []))],
                'program' => [...$base, Rule::in(array_keys($this->programs()))],
                'textarea' => [...$base, 'string', 'max:20000'],
                default => [...$base, 'string', 'max:255'],
            };
        }
        if (isset($config['fields']['end_date'], $config['fields']['start_date'])) {
            $rules['end_date'][] = 'after_or_equal:start_date';
        }
        $rules['files'] = 'nullable|array|max:4';
        $rules['files.*'] = 'file|max:5120|mimes:jpg,jpeg,png,webp,gif,pdf';

        $valid = $request->validate($rules);

        // Columns the table has; anything else a register asks for is kept with the record's data.
        $columns = ['kind', 'date', 'title', 'party', 'second_party', 'reference', 'responsible', 'start_date', 'end_date', 'amount', 'progress', 'body'];
        $data = collect($valid)->only($columns)->all();
        $data['data'] = collect($valid)->except([...$columns, 'files'])->all();
        // A work plan dates itself by when the work starts.
        if (! isset($config['fields']['date'])) {
            $data['date'] = $data['start_date'] ?? today()->toDateString();
        }

        return $data;
    }

    /** Stores files picked (up to 4 kept), drops those ticked for removal. */
    protected function files(Request $request, array $data, array $remove = [])
    {
        $files = collect($data['files'] ?? [])->reject(function ($f) use ($remove) {
            if (in_array($f['path'], $remove, true)) {
                Storage::disk('public')->delete($f['path']);

                return true;
            }

            return false;
        })->values();

        foreach ($request->file('files', []) as $file) {
            $files->push(['name' => $file->getClientOriginalName(), 'path' => $file->store('uploads/office-records', 'public')]);
        }
        $data['files'] = $files->take(4)->values()->all();

        return $data;
    }

    /** Programs of approved budgets a work-plan task can belong to. */
    protected function programs()
    {
        return Office::uses('budgets') ? Budget::programOptions() : [];
    }

    protected function recordData(OfficeRecord $r)
    {
        return [
            'budget_program' => $r->data['budget_program'] ?? null,
            'id' => $r->id, 'number' => $r->number, 'kind' => $r->kind, 'date' => $r->date?->toDateString(), 'bs' => $r->date ? bs_date($r->date) : null,
            'title' => $r->title, 'party' => $r->party, 'second_party' => $r->second_party, 'reference' => $r->reference, 'responsible' => $r->responsible,
            'start_date' => $r->start_date?->toDateString(), 'end_date' => $r->end_date?->toDateString(),
            'end_bs' => $r->end_date ? bs_date($r->end_date) : null, 'amount' => $r->amount, 'progress' => $r->progress,
            'status' => $r->status, 'body' => $r->body, 'signatory_post' => $r->data['signatory_post'] ?? null,
            'overdue' => $r->end_date && $r->end_date->lt(today()) && ! in_array($r->status, ['resolved', 'completed', 'issued'], true),
            'files' => collect($r->data['files'] ?? [])->map(fn ($f) => ['name' => $f['name'], 'path' => $f['path'], 'url' => asset('storage/'.$f['path'])])->values(),
            'update' => route('accounts.office-records.update', $r), 'statusUrl' => route('accounts.office-records.status', $r),
            'destroy' => route('accounts.office-records.destroy', $r), 'print' => route('accounts.office-records.print', $r),
        ];
    }
}
