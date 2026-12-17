<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\CashRegisterSession;
use App\Models\CashRegisterDisbursement;
use App\Services\CashRegisterCircuit;
use App\Support\CashClosurePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CashRegisterController extends Controller
{
    public function index()
    {
        $sessions = CashRegisterSession::query()
            ->where('module', 'shop')
            ->with('user')
            ->orderBy('opened_at', 'desc')
            ->paginate(15);
            
        return view('shop.cash_register.index', compact('sessions'));
    }

    public function showOpenForm()
    {
        $enCours = app(CashRegisterCircuit::class)->enCours(auth()->user(), 'shop');

        if ($enCours) {
            if ($enCours->isPendingReview()) {
                return redirect()->route('shop.orders.index')->with(
                    'warning',
                    'Votre dernier comptage attend le contrôle de '
                    . CashClosurePolicy::witnessLabel()
                    . ' : vous ouvrirez une nouvelle caisse ensuite.'
                );
            }

            return redirect()->route('shop.orders.create')->with('info', 'Vous avez déjà une caisse ouverte.');
        }

        return view('shop.cash_register.open');
    }

    public function open(Request $request)
    {
        $request->validate([
            'opening_amount' => 'required|numeric|min:0',
        ], ['opening_amount.required' => 'Indiquez le fond de caisse initial.', 'opening_amount.numeric' => 'Le fond de caisse doit être un montant en FCFA.']);

        $circuit = app(CashRegisterCircuit::class);

        try {
            $circuit->ouvrir(auth()->user(), 'shop', (int) round($request->opening_amount * 100));
        } catch (\DomainException $e) {
            $enCours = $circuit->enCours(auth()->user(), 'shop');

            if ($enCours && ! $enCours->isPendingReview()) {
                return redirect()->route('shop.orders.create')->with('info', $e->getMessage());
            }

            return redirect()->route('shop.orders.index')->with('warning', $e->getMessage());
        }

        return redirect()->route('shop.orders.create')->with('success', 'Caisse ouverte avec succès. Bon travail !');
    }

    public function showCloseForm()
    {
        $session = CashRegisterSession::where('user_id', auth()->id())
            
            ->where('module', 'shop')
            ->whereNull('closed_at')
            ->where('status', 'open')
            ->firstOrFail();

        // Le détail nourrit l'écran ; le total, lui, vient de la même méthode
        // que celle utilisée à l'enregistrement de la clôture.
        $cashOrdersTotal = $session->shopOrders()
            ->where('payment_method', 'cash')
            ->where('payment_status', 'paid')
            ->sum('total_amount');
        $disbursementsTotal = $session->disbursements()->sum('amount');

        return view('shop.cash_register.close', [
            'session' => $session,
            'theoretical_amount' => $session->theoreticalBalance(),
            'cash_orders_total' => $cashOrdersTotal,
            'disbursements_total' => $disbursementsTotal,
            'disbursements' => $session->disbursements
        ]);
    }

    public function close(Request $request)
    {
        $session = CashRegisterSession::where('user_id', auth()->id())
            
            ->where('module', 'shop')
            ->whereNull('closed_at')
            ->where('status', 'open')
            ->firstOrFail();

        $request->validate([
            'actual_closing_amount' => 'required|numeric|min:0',
            'closing_notes' => 'nullable|string',
        ], ['actual_closing_amount.required' => 'Indiquez le montant compté dans le tiroir-caisse.', 'actual_closing_amount.numeric' => 'Le montant compté doit être un nombre en FCFA.']);

        // Même circuit que toutes les caisses (CashRegisterCircuit) : le
        // solde théorique est recalculé, jamais reçu de la requête, et la
        // caisse attend la contresignature de la comptabilité.
        app(\App\Services\CashRegisterCircuit::class)->compter(
            $session,
            (int) round($request->actual_closing_amount * 100),
            $request->closing_notes
        );
        $aContresigner = CashClosurePolicy::requiresWitness('shop');

        if ($aContresigner) {
            return redirect()->route('shop.orders.index')->with(
                'success',
                'Comptage enregistré. La caisse sera close après contrôle par '
                . CashClosurePolicy::witnessLabel() . '.'
            );
        }

        return redirect()->route('shop.orders.index')->with('success', 'Caisse fermée avec succès.');
    }

    public function storeDisbursement(Request $request)
    {
        $session = CashRegisterSession::where('user_id', auth()->id())
            
            ->where('module', 'shop')
            ->whereNull('closed_at')
            ->where('status', 'open')
            ->firstOrFail();

        $request->validate([
            'amount' => 'required|numeric|min:1',
            'reason' => 'required|string|max:255',
        ], ['amount.required' => 'Indiquez le montant de la sortie.', 'amount.min' => 'Le montant de la sortie doit être positif.', 'reason.required' => 'Indiquez le motif de la sortie.']);

        CashRegisterDisbursement::create([
            'cash_register_session_id' => $session->id,
            'user_id' => auth()->id(),
            'amount' => $request->amount * 100, // cents
            'reason' => $request->reason,
        ]);

        return back()->with('success', 'Sortie de caisse (décaissement) enregistrée.');
    }
}
