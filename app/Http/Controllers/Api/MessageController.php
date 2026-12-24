<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Journal, Message, Role, User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Ouvert à tous les rôles : chacun ne voit que ses messages reçus et envoyés. */
class MessageController extends Controller
{
    /** Messages reçus ou envoyés, le plus récent en premier, 20 par page. */
    public function index(Request $r)
    {
        $r->validate([
            'boite' => 'nullable|in:recus,envoyes',
            'type' => 'nullable|in:alerte,message,non_lu',
            'du' => 'nullable|date',
            'au' => 'nullable|date',
        ]);
        $envoyes = $r->boite === 'envoyes';
        $mots = preg_split('/\s+/', $r->string('q')->trim(), -1, PREG_SPLIT_NO_EMPTY);

        $messages = $envoyes
            ? Message::where('auteur_id', $r->user()->id)->withCount([
                'lecteurs as total',
                'lecteurs as lus' => fn ($q) => $q->whereNotNull('message_user.lu_le'),
            ])
            : $this->recus($r->user())
                ->when($r->type === 'non_lu', fn ($q) => $q->whereNull('message_user.lu_le'))
                ->when(in_array($r->type, ['alerte', 'message']), fn ($q) => $q->where('alerte', $r->type === 'alerte'));

        return $messages
            ->where(function ($query) use ($mots) {
                foreach ($mots as $mot) {
                    $query->whereAny(['titre', 'contenu', 'auteur', 'destinataires'], 'like', "%$mot%");
                }
            })
            ->when($r->du, fn ($q, $du) => $q->whereDate('created_at', '>=', $du))
            ->when($r->au, fn ($q, $au) => $q->whereDate('created_at', '<=', $au))
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(20);
    }

    /** Pour la cloche : le nombre de messages non lus et les 5 derniers reçus. */
    public function resume(Request $r)
    {
        return [
            'non_lus' => $this->recus($r->user())->whereNull('message_user.lu_le')->count(),
            'derniers' => $this->recus($r->user())->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get(),
        ];
    }

    /** À qui on peut écrire. Les rôles ne sont proposés qu'avec la permission « messages.diffuser ». */
    public function destinataires(Request $r)
    {
        return [
            'utilisateurs' => User::where('actif', true)->whereKeyNot($r->user()->id)->orderBy('name')->get(['id', 'name']),
            'roles' => $r->user()->peut('messages.diffuser')
                ? Role::whereHas('utilisateurs', fn ($q) => $q->where('actif', true)->whereKeyNot($r->user()->id))
                    ->orderBy('nom')->get(['id', 'nom'])->map->only('id', 'nom')
                : [],
        ];
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'vers' => 'required|in:utilisateur,role,tous',
            'destinataire_id' => 'required_unless:vers,tous|nullable|integer',
            'titre' => 'required|string|max:120',
            'contenu' => 'required|string|max:2000',
            'important' => 'boolean',
        ], [
            'vers.*' => 'Choisissez un destinataire.',
            'destinataire_id.*' => 'Choisissez un destinataire.',
            'titre.*' => 'Entrez un objet de 120 caractères au plus.',
            'contenu.*' => 'Écrivez un message de 2000 caractères au plus.',
        ]);
        abort_unless($d['vers'] === 'utilisateur' || $r->user()->peut('messages.diffuser'), 403,
            'Votre rôle permet d’écrire à une seule personne à la fois.');

        $users = User::where('actif', true)->whereKeyNot($r->user()->id)
            ->when($d['vers'] === 'utilisateur', fn ($q) => $q->whereKey($d['destinataire_id']))
            ->when($d['vers'] === 'role', fn ($q) => $q->where('role_id', $d['destinataire_id']))
            ->get();
        abort_if($users->isEmpty(), 422, 'Aucun compte actif ne peut recevoir ce message.');
        $destinataires = match ($d['vers']) {
            'utilisateur' => $users->first()->name,
            'role' => 'Rôle '.Role::find($d['destinataire_id'])->nom,
            'tous' => 'Toute l’équipe',
        };

        DB::transaction(function () use ($d, $destinataires, $r, $users) {
            Message::create([
                'auteur_id' => $r->user()->id,
                'auteur' => $r->user()->name,
                'important' => $d['important'] ?? false,
                'destinataires' => $destinataires,
                'titre' => $d['titre'],
                'contenu' => $d['contenu'],
            ])->lecteurs()->attach($users);
            // Le texte reste privé : l'historique dit seulement à qui on a écrit
            Journal::noter('messages', 'ajout', "Message envoyé : $destinataires");
        });

        return response()->json(['destinataires' => $destinataires], 201);
    }

    /** Ouvre un message reçu : il devient lu. */
    public function lire(Request $r, int $message)
    {
        $m = $this->recus($r->user())->findOrFail($message);
        if (! $m->lu) {
            $m->lecteurs()->updateExistingPivot($r->user()->id, ['lu_le' => now()]);
            $m->lu = true;
        }

        return $m;
    }

    public function toutLire(Request $r)
    {
        DB::table('message_user')->where('user_id', $r->user()->id)->whereNull('lu_le')->update(['lu_le' => now()]);

        return response()->noContent();
    }

    /** Enlève le message de sa propre boîte : les autres le gardent. */
    public function destroy(Request $r, int $message)
    {
        $this->recus($r->user())->findOrFail($message)
            ->lecteurs()->updateExistingPivot($r->user()->id, ['lu_le' => now(), 'supprime_le' => now()]);

        return response()->noContent();
    }

    private function recus(User $user): Builder
    {
        return Message::query()
            ->join('message_user', 'message_user.message_id', '=', 'messages.id')
            ->where('message_user.user_id', $user->id)->whereNull('message_user.supprime_le')
            ->select('messages.*')->selectRaw('message_user.lu_le is not null as lu');
    }
}
