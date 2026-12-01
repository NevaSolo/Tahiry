<?php

namespace App\Console\Commands;

use App\Models\Facture;
use App\Services\Facturation;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Enregistre le paiement d'une facture en ligne de commande (même opération que l'écran Factures du back-office).
 *
 *   php artisan tahiry:facture-payee FAC-2026-0011 --moyen=mvola --reference=MP261201.1234.A56789
 */
class EnregistrerPaiementFacture extends Command
{
    protected $signature = 'tahiry:facture-payee {numero} {--moyen=virement : virement, mvola, orange_money, especes, cheque} {--reference= : référence du paiement} {--date= : date du paiement AAAA-MM-JJ (par défaut : aujourd\'hui)}';

    protected $description = 'Marque une facture comme payée';

    public function handle(Facturation $facturation): int
    {
        $facture = Facture::where('numero', $this->argument('numero'))->first();

        if (! $facture) {
            $this->error('Facture introuvable : '.$this->argument('numero'));

            return self::FAILURE;
        }

        try {
            $facturation->marquerPayee(
                $facture,
                $this->option('moyen'),
                $this->option('reference'),
                $this->option('date') ? Carbon::createFromFormat('Y-m-d', $this->option('date')) : null,
            );
        } catch (ValidationException $e) {
            $this->error(collect($e->errors())->flatten()->first());

            return self::FAILURE;
        }

        $this->info("{$facture->numero} : payée ({$this->option('moyen')}) le {$facture->payee_le->format('d/m/Y')}.");

        return self::SUCCESS;
    }
}
