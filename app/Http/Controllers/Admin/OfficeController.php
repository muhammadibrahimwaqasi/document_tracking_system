<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOfficeRequest;
use App\Http\Requests\UpdateOfficeRequest;
use App\Models\Office;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class OfficeController extends Controller
{
    public function index(): View
    {
        $offices = Office::with('parent')->orderBy('name')->get();

        return view('admin.offices.index', [
            'offices' => $offices,
            'rows' => $this->flattenTree($offices),
        ]);
    }

    public function create(): View
    {
        return view('admin.offices.create', [
            'offices' => Office::orderBy('name')->get(),
        ]);
    }

    public function store(StoreOfficeRequest $request): RedirectResponse
    {
        Office::create($this->payload($request->validated()));

        return redirect()->route('admin.offices.index')->with('status', 'Office created.');
    }

    public function edit(Office $office): View
    {
        return view('admin.offices.edit', [
            'office' => $office,
            'offices' => Office::whereKeyNot($office->id)->orderBy('name')->get(),
        ]);
    }

    public function update(UpdateOfficeRequest $request, Office $office): RedirectResponse
    {
        $data = $this->payload($request->validated());

        if ($this->wouldCreateCycle($office, $data['parent_id'] ?? null)) {
            return back()->withInput()->withErrors([
                'parent_id' => 'An office cannot be its own ancestor.',
            ]);
        }

        $office->update($data);

        return redirect()->route('admin.offices.index')->with('status', 'Office updated.');
    }

    public function destroy(Office $office): RedirectResponse
    {
        $office->delete();

        return redirect()->route('admin.offices.index')->with('status', 'Office deleted.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payload(array $data): array
    {
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        return $data;
    }

    /**
     * @param  Collection<int, Office>  $offices
     * @return array<int, array{office: Office, depth: int}>
     */
    private function flattenTree(Collection $offices): array
    {
        $grouped = $offices->groupBy(fn (Office $office): int => $office->parent_id ?? 0);
        $rows = [];

        $walk = function (int $parentId, int $depth) use (&$walk, &$rows, $grouped): void {
            foreach ($grouped->get($parentId, collect()) as $office) {
                $rows[] = ['office' => $office, 'depth' => $depth];
                $walk($office->id, $depth + 1);
            }
        };

        $walk(0, 0);

        return $rows;
    }

    private function wouldCreateCycle(Office $office, ?int $parentId): bool
    {
        while ($parentId !== null) {
            if ($parentId === $office->id) {
                return true;
            }

            $parentId = Office::whereKey($parentId)->value('parent_id');
        }

        return false;
    }
}
