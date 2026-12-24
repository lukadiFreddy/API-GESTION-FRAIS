<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Journal, User};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class JournalController extends Controller
{
    /** Toutes les opérations, la plus récente en premier, 20 par page. */
    public function index(Request $r)
    {
        $r->validate([
            'module' => ['nullable', Rule::in(Journal::MODULES)],
            'action' => ['nullable', Rule::in(Journal::ACTIONS)],
            'user_id' => 'nullable|integer',
            'du' => 'nullable|date',
            'au' => 'nullable|date',
        ]);
        $mots = preg_split('/\s+/', $r->string('q')->trim(), -1, PREG_SPLIT_NO_EMPTY);

        $page = Journal::query()
            ->where(function ($query) use ($mots) {
                foreach ($mots as $mot) {
                    $query->whereAny(['description', 'auteur'], 'like', "%$mot%");
                }
            })
            ->when($r->module, fn ($q, $module) => $q->where('module', $module))
            ->when($r->action, fn ($q, $action) => $q->where('action', $action))
            ->when($r->user_id, fn ($q, $id) => $q->where('user_id', $id))
            ->when($r->du, fn ($q, $du) => $q->whereDate('created_at', '>=', $du))
            ->when($r->au, fn ($q, $au) => $q->whereDate('created_at', '<=', $au))
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(20);

        return $page->toArray() + ['utilisateurs' => User::orderBy('name')->get(['id', 'name'])];
    }
}
