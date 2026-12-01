<#import "template.ftl" as layout>
<#--
  Page de connexion (maquette 1). Mêmes champs et identifiants HTML que base/login/login.ftl
  (username, password, rememberMe, kc-login) pour rester compatible avec Keycloak.
-->
<@layout.registrationLayout displayMessage=!messagesPerField.existsError('username','password') displayInfo=realm.password && realm.registrationAllowed && !registrationDisabled??; section>
    <#if section = "header">
        ${msg("loginAccountTitle")}
        <span class="sous-titre">${msg("tahirySousTitre")}</span>
    <#elseif section = "form">
        <#if realm.password>
            <form id="kc-form-login" class="formulaire" onsubmit="login.disabled = true; return true;" action="${url.loginAction}" method="post" novalidate>
                <#if !usernameHidden??>
                    <div class="champ">
                        <label for="username"><#if !realm.loginWithEmailAllowed>${msg("username")}<#elseif !realm.registrationEmailAsUsername>${msg("usernameOrEmail")}<#else>${msg("email")}</#if></label>
                        <input tabindex="1" id="username" name="username" value="${(login.username!'')}" type="text"
                               autofocus autocomplete="username" dir="ltr" placeholder="nom@entreprise.mg"
                               aria-invalid="<#if messagesPerField.existsError('username','password')>true</#if>"
                               <#if messagesPerField.existsError('username','password')>aria-describedby="input-error"</#if> />
                        <#if messagesPerField.existsError('username','password')>
                            <span id="input-error" class="erreur-champ" aria-live="polite">
                                ${kcSanitize(messagesPerField.getFirstError('username','password'))?no_esc}
                            </span>
                        </#if>
                    </div>
                </#if>

                <div class="champ">
                    <label for="password">${msg("password")}</label>
                    <div class="champ-mot-de-passe">
                        <input tabindex="2" id="password" name="password" type="password" autocomplete="current-password" dir="ltr"
                               aria-invalid="<#if messagesPerField.existsError('username','password')>true</#if>" />
                        <button type="button" class="afficher-mdp" aria-controls="password" aria-pressed="false"
                                data-afficher="${msg("tahiryAfficher")}" data-masquer="${msg("tahiryMasquer")}">${msg("tahiryAfficher")}</button>
                    </div>
                    <#if usernameHidden?? && messagesPerField.existsError('username','password')>
                        <span id="input-error" class="erreur-champ" aria-live="polite">
                            ${kcSanitize(messagesPerField.getFirstError('username','password'))?no_esc}
                        </span>
                    </#if>
                </div>

                <div class="options">
                    <#if realm.rememberMe && !usernameHidden??>
                        <label class="case">
                            <input tabindex="3" id="rememberMe" name="rememberMe" type="checkbox" <#if login.rememberMe??>checked</#if>>
                            ${msg("rememberMe")}
                        </label>
                    <#else>
                        <span></span>
                    </#if>
                    <#if realm.resetPasswordAllowed>
                        <a tabindex="5" class="lien" href="${url.loginResetCredentialsUrl}">${msg("doForgotPassword")}</a>
                    </#if>
                </div>

                <input type="hidden" id="id-hidden-input" name="credentialId" <#if auth.selectedCredential?has_content>value="${auth.selectedCredential}"</#if>/>
                <button tabindex="4" class="bouton-principal" name="login" id="kc-login" type="submit">${msg("doLogIn")}</button>
            </form>

            <script>
                // Bouton « Afficher / Masquer » du mot de passe
                document.querySelectorAll('.afficher-mdp').forEach(function (bouton) {
                    bouton.addEventListener('click', function () {
                        var champ = document.getElementById(bouton.getAttribute('aria-controls'));
                        var visible = champ.type === 'text';
                        champ.type = visible ? 'password' : 'text';
                        bouton.textContent = visible ? bouton.dataset.afficher : bouton.dataset.masquer;
                        bouton.setAttribute('aria-pressed', String(!visible));
                    });
                });
            </script>
        </#if>
    <#elseif section = "info">
        <#if realm.password && realm.registrationAllowed && !registrationDisabled??>
            <p>${msg("noAccount")} <a class="lien" tabindex="6" href="${url.registrationUrl}">${msg("doRegister")}</a></p>
        </#if>
    <#elseif section = "socialProviders">
        <#if realm.password && social?? && social.providers?has_content>
            <div class="fournisseurs">
                <p class="separateur"><span>${msg("identity-provider-login-label")}</span></p>
                <#list social.providers as p>
                    <a id="social-${p.alias}" class="bouton-secondaire" href="${p.loginUrl}">${p.displayName!}</a>
                </#list>
            </div>
        </#if>
    </#if>
</@layout.registrationLayout>
