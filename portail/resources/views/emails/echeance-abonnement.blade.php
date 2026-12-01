{{-- E-mail d'alerte d'échéance (F-31). Tableaux et styles en ligne : présentation fiable dans les messageries. --}}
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
                        <p style="margin:0 0 12px;font-size:15px;line-height:1.6;">
                            L’abonnement <strong>« {{ $offre }} »</strong> de <strong>{{ $organisation }}</strong> prend fin le
                            <strong>{{ $finLe }}</strong>{{ $joursRestants > 1 ? ", dans {$joursRestants} jours" : '' }}.
                        </p>
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0;background:#fdebdc;border-left:4px solid #e07a2e;border-radius:6px;">
                            <tr>
                                <td style="padding:12px 14px;font-size:14px;line-height:1.6;color:#9a4a12;">
                                    Sans renouvellement, vos outils restent accessibles pendant un délai de grâce de {{ $joursGrace }} jours,
                                    jusqu’au <strong>{{ $finAcces }}</strong>. Ils seront ensuite <strong>fermés pour tous les utilisateurs</strong>
                                    de votre organisation. Vos données sont conservées.
                                </td>
                            </tr>
                        </table>
                        @if (count($outils))
                            <p style="margin:0 0 6px;font-size:13px;color:#64748b;">Outils concernés :</p>
                            <p style="margin:0 0 12px;font-size:14px;color:#0f172a;">{{ implode(' · ', $outils) }}</p>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td style="padding:12px 28px 8px;">
                        <table role="presentation" cellpadding="0" cellspacing="0">
                            <tr>
                                <td style="background:#0f766e;border-radius:4px;">
                                    <a href="{{ $lien }}" style="display:inline-block;padding:13px 26px;font-size:15px;font-weight:600;color:#ffffff;text-decoration:none;">Renouveler mon abonnement</a>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="padding:12px 28px 28px;font-size:13px;line-height:1.6;color:#64748b;">
                        Si le renouvellement est déjà en cours, vous pouvez ignorer ce message.
                        <p style="margin:14px 0 0;">Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur :<br>
                            <a href="{{ $lien }}" style="color:#0f766e;word-break:break-all;">{{ $lien }}</a></p>
                    </td>
                </tr>
                <tr>
                    <td style="background:#f8fafc;border-top:1px solid #e2e8f0;padding:16px 28px;font-size:12px;line-height:1.5;color:#64748b;">
                        Tahiry · Antananarivo, Madagascar. Vous recevez cet e-mail en tant qu’administrateur ou gestionnaire de la
                        facturation de {{ $organisation }}. Message automatique, merci de ne pas y répondre.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
