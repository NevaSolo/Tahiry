<?php

namespace App\Mail;

use App\Models\Agent;
use App\Support\Format;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** E-mail du matin : échéances de l'agent (aujourd'hui, prochains jours, en retard). */
class RecapitulatifEcheancesMail extends Mailable
{
    use Queueable;

    /** @param  array{aujourdhui: \Illuminate\Support\Collection, aVenir: \Illuminate\Support\Collection, enRetard: \Illuminate\Support\Collection, jours: int}  $contenu */
    public function __construct(public readonly Agent $agent, public readonly array $contenu) {}

    public function envelope(): Envelope
    {
        $n = $this->contenu['aujourdhui']->count();
        $parties = array_filter([
            $n ? __(':n à encaisser aujourd’hui', ['n' => $n]) : null,
            $this->contenu['aVenir']->count() ? __(':n à rappeler', ['n' => $this->contenu['aVenir']->count()]) : null,
            $this->contenu['enRetard']->count() ? __(':n en retard', ['n' => $this->contenu['enRetard']->count()]) : null,
        ]);

        return new Envelope(subject: __('Vos échéances du :date : :detail', ['date' => Format::date(today()), 'detail' => implode(', ', $parties)]));
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.recapitulatif-echeances',
            text: 'mail.recapitulatif-echeances-texte',
        );
    }
}
