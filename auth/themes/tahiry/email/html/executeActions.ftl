<#-- E-mail envoyé à l'invitation (action UPDATE_PASSWORD) : choisir son mot de passe. -->
<#import "template.ftl" as layout>
<#assign prenom = (user.firstName)!"">
<#assign duree = linkExpirationFormatter(linkExpiration)>
<@layout.emailLayout
    titre=msg("tahiryInvitationTitre")
    texteBouton=msg("tahiryInvitationBouton")
    lien=link
    apresBouton=msg("tahiryInvitationApres", duree)>
    <p style="margin:0 0 12px;">${msg("tahiryBonjour", prenom)}</p>
    <p style="margin:0 0 12px;">${msg("tahiryInvitationTexte")}</p>
</@layout.emailLayout>
