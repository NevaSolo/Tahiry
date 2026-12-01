<#--
  Mise en page commune des e-mails Tahiry. Tableaux et styles en ligne : seule présentation fiable
  dans les logiciels de messagerie (Gmail, Outlook…).
  Paramètres : titre, texteBouton, lien, (contenu imbriqué = paragraphes avant le bouton), apresBouton.
-->
<#macro emailLayout titre="" texteBouton="" lien="" apresBouton="">
<!DOCTYPE html>
<html lang="${locale.language!'fr'}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>${titre}</title>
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
                        <h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;color:#0f172a;">${titre}</h1>
                        <div style="font-size:15px;line-height:1.6;color:#334155;">
                            <#nested>
                        </div>
                    </td>
                </tr>
                <#if lien?has_content>
                <tr>
                    <td style="padding:16px 28px 8px;">
                        <table role="presentation" cellpadding="0" cellspacing="0">
                            <tr>
                                <td style="background:#0f766e;border-radius:4px;">
                                    <a href="${lien}" style="display:inline-block;padding:13px 26px;font-size:15px;font-weight:600;color:#ffffff;text-decoration:none;">${texteBouton}</a>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                </#if>
                <tr>
                    <td style="padding:12px 28px 28px;font-size:13px;line-height:1.6;color:#64748b;">
                        ${apresBouton}
                        <#if lien?has_content>
                            <p style="margin:14px 0 0;">${msg("tahiryLienTexte")}<br>
                                <a href="${lien}" style="color:#0f766e;word-break:break-all;">${lien}</a></p>
                        </#if>
                    </td>
                </tr>
                <tr>
                    <td style="background:#f8fafc;border-top:1px solid #e2e8f0;padding:16px 28px;font-size:12px;line-height:1.5;color:#64748b;">
                        ${msg("tahiryPiedEmail")}
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
</#macro>
