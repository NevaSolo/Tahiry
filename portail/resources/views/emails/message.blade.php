{{-- Gabarit commun des e-mails du portail (demandes, suivi). Tableaux et styles en ligne pour les messageries.
     Variables : objet, prenom, paragraphes[], details[libellé => valeur], encadre?, bouton{libelle, lien}?, mention --}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $objet }}</title>
</head>
<body style="margin:0;padding:0;background:#f8fafc;font-family:'Segoe UI',Roboto,Arial,sans-serif;color:#334155;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;padding:32px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                <tr>
                    <td style="background:#0f766e;padding:22px 28px;">
                        <table role="presentation" cellpadding="0" cellspacing="0">
                            <tr>
                                <td style="width:36px;height:36px;background:#ffffff;border-radius:9px;text-align:center;vertical-align:middle;font-size:18px;font-weight:700;color:#0f766e;">T</td>
                                <td style="padding-left:12px;font-size:20px;font-weight:700;color:#ffffff;">Tahiry</td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="padding:32px 28px 8px;">
                        <h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;color:#0f172a;">{{ $objet }}</h1>
                        <p style="margin:0 0 12px;font-size:15px;line-height:1.6;">Bonjour {{ $prenom }},</p>
                        @foreach ($paragraphes as $paragraphe)
                            <p style="margin:0 0 12px;font-size:15px;line-height:1.6;">{{ $paragraphe }}</p>
                        @endforeach

                        @if (! empty($details))
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:12px 0 16px;border:1px solid #e2e8f0;border-radius:6px;">
                                @foreach ($details as $libelle => $valeur)
                                    <tr>
                                        <td style="padding:8px 12px;font-size:13px;color:#64748b;width:38%;border-bottom:1px solid #f1f5f9;vertical-align:top;">{{ $libelle }}</td>
                                        <td style="padding:8px 12px;font-size:14px;color:#0f172a;border-bottom:1px solid #f1f5f9;white-space:pre-line;">{{ $valeur }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        @endif

                        @if (! empty($encadre))
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0;background:#ccfbf1;border-left:4px solid #0f766e;border-radius:6px;">
                                <tr>
                                    <td style="padding:12px 14px;font-size:14px;line-height:1.6;color:#115e59;white-space:pre-line;">{{ $encadre }}</td>
                                </tr>
                            </table>
                        @endif
                    </td>
                </tr>
                @if (! empty($bouton))
                    <tr>
                        <td style="padding:12px 28px 8px;">
                            <table role="presentation" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td style="background:#0f766e;border-radius:4px;">
                                        <a href="{{ $bouton['lien'] }}" style="display:inline-block;padding:13px 26px;font-size:15px;font-weight:600;color:#ffffff;text-decoration:none;">{{ $bouton['libelle'] }}</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:12px 28px 28px;font-size:13px;line-height:1.6;color:#64748b;">
                            Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur :<br>
                            <a href="{{ $bouton['lien'] }}" style="color:#0f766e;word-break:break-all;">{{ $bouton['lien'] }}</a>
                        </td>
                    </tr>
                @endif
                <tr>
                    <td style="background:#f8fafc;border-top:1px solid #e2e8f0;padding:16px 28px;font-size:12px;line-height:1.5;color:#64748b;">
                        Tahiry · Antananarivo, Madagascar. {{ $mention }} Message automatique, merci de ne pas y répondre.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
