<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Shared CRUD for the small trilingual reference tables (architecture §2.2,
 * §5.1). Subclasses only describe their model, validation and usage guard:
 * codes are editable here, except for COD statuses which have their own
 * controller because their codes are fixed by the state machine.
 */
abstract class ReferenceController extends Controller
{
    /**
     * @return array{
     *     model: class-string<Model>, key: string, route: string,
     *     table: string, columns: list<string>, inUse: callable(Model): bool,
     *     extra?: array<string, string>
     * }
     */
    abstract protected function definition(): array;

    public function index(): View
    {
        $definition = $this->definition();
        $modelClass = $definition['model'];

        $items = $modelClass::query()
            ->with($definition['with'] ?? [])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(15);

        return view('admin.references.index', [
            'items' => $items,
            'definition' => $definition,
            'resource' => $definition['route'],
            'title' => __('admin.'.$definition['key']),
        ]);
    }

    public function create(): View
    {
        $definition = $this->definition();
        $modelClass = $definition['model'];

        return view('admin.references.form', [
            'item' => new $modelClass(['is_active' => true, 'sort_order' => 0]),
            'definition' => $definition,
            'resource' => $definition['route'],
            'title' => __('admin.common.new'),
            'sites' => $this->siteOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $definition = $this->definition();
        $modelClass = $definition['model'];

        $validated = $this->normalise($request->validate($this->rules($definition, 0)));
        $item = null;

        DB::transaction(function () use ($definition, $modelClass, $validated, $request, &$item): void {
            $item = $modelClass::create($validated);
            $this->audit('admin.'.$definition['key'].'.created', $item, $request, null, $item->getAttributes());
        });

        return redirect()->route($definition['route'].'.index')
            ->with('success', __('admin.common.created'));
    }

    public function edit(int|string $item): View
    {
        $definition = $this->definition();
        $item = $this->find($definition, $item);

        return view('admin.references.form', [
            'item' => $item,
            'definition' => $definition,
            'resource' => $definition['route'],
            'title' => __('admin.common.edit'),
            'sites' => $this->siteOptions(),
        ]);
    }

    public function update(Request $request, int|string $item): RedirectResponse
    {
        $definition = $this->definition();
        $item = $this->find($definition, $item);
        $validated = $this->normalise($request->validate($this->rules($definition, (int) $item->getKey())));
        $old = $item->getAttributes();

        DB::transaction(function () use ($definition, $item, $validated, $request, $old): void {
            $item->fill($validated)->save();
            $this->audit('admin.'.$definition['key'].'.updated', $item, $request, $old, $item->getAttributes());
        });

        return redirect()->route($definition['route'].'.index')
            ->with('success', __('admin.common.updated'));
    }

    public function destroy(Request $request, int|string $item): RedirectResponse
    {
        $definition = $this->definition();
        $item = $this->find($definition, $item);

        if (($definition['inUse'])($item)) {
            return back()->withErrors(['delete' => __('admin.common.in_use')]);
        }

        DB::transaction(function () use ($definition, $item, $request): void {
            $this->audit('admin.'.$definition['key'].'.deleted', $item, $request, $item->getAttributes(), null);
            $item->delete();
        });

        return redirect()->route($definition['route'].'.index')
            ->with('success', __('admin.common.deleted'));
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    private function rules(array $definition, int $id): array
    {
        $rules = [
            'code' => ['required', 'string', 'max:'.($definition['code_max'] ?? 30), 'unique:'.$definition['table'].',code,'.$id],
            'name_fr' => ['required', 'string', 'max:150'],
            'name_en' => ['nullable', 'string', 'max:150'],
            'name_ar' => ['nullable', 'string', 'max:150'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
        ];

        foreach ($definition['extra'] ?? [] as $field => $rule) {
            $rules[$field] = $rule;
        }

        return $rules;
    }

    /**
     * @return Collection<int, Site>
     */
    private function siteOptions(): Collection
    {
        return Site::query()->orderBy('sort_order')->get();
    }

    /**
     * The `name_en` / `name_ar` columns are NOT NULL: fall back to French so an
     * empty translated label never breaks the insert.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normalise(array $validated): array
    {
        foreach (['name_en', 'name_ar'] as $field) {
            $validated[$field] = filled($validated[$field] ?? null)
                ? $validated[$field]
                : $validated['name_fr'];
        }

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function find(array $definition, int|string $id): Model
    {
        $modelClass = $definition['model'];

        return $modelClass::query()->findOrFail($id);
    }

    private function audit(string $action, Model $item, Request $request, ?array $old, ?array $new): void
    {
        app(AuditLogger::class)->log($action, $item, $request->user(), $old, $new, $request);
    }
}
