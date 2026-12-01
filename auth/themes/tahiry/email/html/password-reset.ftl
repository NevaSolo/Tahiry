<#-- E-mail « mot de passe oublié ». -->
<#import "template.ftl" as layout>
<@layout.emailLayout
    titre=msg("tahiryOubliTitre")
    texteBouton=msg("tahiryOubliBouton")
    lien=link
    apresBouton=msg("tahiryOubliApres", linkExpirationFormatter(linkExpiration))>
    <p style="margin:0 0 12px;">${msg("tahiryBonjour", (user.firstName)!"")}</p>
    <p style="margin:0 0 12px;">${msg("tahiryOubliTexte")}</p>
</@layout.emailLayout>
