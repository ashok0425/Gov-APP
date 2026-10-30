<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Category;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * The menu nodes a login is pinned to, from the category picker — shared by
 * the staff screen and an office's logins.
 */
trait PinsCategories
{
    /**
     * The nodes the employee is pinned to: every pick on every level, as
     * ticked. A category ticked without its subcategories gives the employee
     * that category alone; ticking a subcategory or child too is what puts
     * it on their post form. A pick whose parent was not ticked has no way
     * to be reached, so it is dropped. Each has to be somewhere the current
     * admin can reach. Nothing picked leaves the employee unrestricted.
     */
    protected function assignedCategories(Request $request)
    {
        $ids = collect(['category', 'subcategory', 'child', 'grandchild'])
            ->flatMap(fn ($field) => (array) $request->input($field, []))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $nodes = Category::with('parent.parent.parent')->whereIn('id', $ids)->get();
        $pinned = $nodes
            ->filter(fn ($node) => $node->ancestors()->every(fn ($ancestor) => $ids->contains($ancestor->id)))
            ->pluck('id');

        $reachable = Category::accessibleBy(Auth::user())->whereIn('id', $pinned)->count();

        if ($reachable !== $pinned->count()) {
            throw ValidationException::withMessages([
                'category' => 'You can only assign categories you have access to.',
            ]);
        }

        return $pinned->all();
    }

    /** The picker's preselection: each pinned node and its path, by level. */
    protected function selectedLevels(User $user)
    {
        $levels = array_fill(0, Category::MAX_DEPTH, []);

        foreach ($user->categories as $category) {
            foreach ($category->ancestors()->push($category)->values() as $depth => $node) {
                $levels[$depth][] = $node->id;
            }
        }

        return array_map(fn ($ids) => array_values(array_unique($ids)), $levels);
    }
}
