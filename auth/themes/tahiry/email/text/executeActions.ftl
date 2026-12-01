<#ftl output_format="plainText">
${msg("tahiryBonjour", (user.firstName)!"")}

${msg("tahiryInvitationTexte")}

${msg("tahiryInvitationBouton")} :
${link}

${msg("tahiryInvitationApres", linkExpirationFormatter(linkExpiration))}

--
${msg("tahiryPiedEmail")}
