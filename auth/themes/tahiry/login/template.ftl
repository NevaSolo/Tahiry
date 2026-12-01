<#import "footer.ftl" as loginFooter>
<#--
  Gabarit commun à toutes les pages de connexion Keycloak (connexion, mot de passe oublié, erreurs…).
  Mise en page de la maquette 1 : panneau vert à gauche, formulaire à droite.
  Reprend les sections de base/login/template.ftl (header, show-username, form, socialProviders, info).
-->
<#macro registrationLayout bodyClass="" displayInfo=false displayMessage=true displayRequiredFields=false>
<!DOCTYPE html>
<html<#if realm.internationalizationEnabled> lang="${locale.currentLanguageTag}" dir="${(locale.rtl)?then('rtl','ltr')}"</#if>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0f766e">
    <title>${msg("loginTitle",(realm.displayName!''))}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <#if properties.styles?has_content>
        <#list properties.styles?split(' ') as style>
            <link href="${url.resourcesPath}/${style}" rel="stylesheet" />
        </#list>
    </#if>
    <#if scripts??>
        <#list scripts as script>
            <script src="${script}" type="text/javascript"></script>
        </#list>
    </#if>
    <script type="importmap">
        { "imports": { "rfc4648": "${url.resourcesCommonPath}/vendor/rfc4648/rfc4648.js" } }
    </script>
    <script type="module">
        import { startSessionPolling } from "${url.resourcesPath}/js/authChecker.js";
        startSessionPolling("${url.ssoLoginInOtherTabsUrl?no_esc}");
    </script>
</head>

<body class="tahiry ${bodyClass}">
<div class="page">

    <#-- Panneau de marque (masqué en grande partie sur mobile) -->
    <aside class="marque" aria-hidden="true">
        <div class="marque-logo">
            <span class="logo-carre">T</span>
            <span class="logo-nom">Tahiry</span>
        </div>
        <p class="marque-accroche">${msg("tahiryAccroche")}</p>
        <ul class="marque-points">
            <li>${msg("tahiryPoint1")}</li>
            <li>${msg("tahiryPoint2")}</li>
            <li>${msg("tahiryPoint3")}</li>
        </ul>
        <p class="marque-pied">&copy; ${.now?string('yyyy')} Tahiry &middot; Antananarivo</p>
    </aside>

    <main class="zone-formulaire">
        <div class="carte">
            <header class="entete">
                <#if !(auth?has_content && auth.showUsername() && !auth.showResetCredentials())>
                    <h1 id="kc-page-title"><#nested "header"></h1>
                    <#if displayRequiredFields>
                        <p class="sous-titre"><span class="requis">*</span> ${msg("requiredFields")}</p>
                    </#if>
                <#else>
                    <h1 id="kc-page-title"><#nested "header"></h1>
                    <#nested "show-username">
                    <div id="kc-username" class="utilisateur-tente">
                        <span id="kc-attempted-username">${auth.attemptedUsername}</span>
                        <a id="reset-login" href="${url.loginRestartFlowUrl}">${msg("restartLoginTooltip")}</a>
                    </div>
                </#if>
            </header>

            <#-- Les actions demandées par une application n'affichent pas l'avertissement de connexion -->
            <#if displayMessage && message?has_content && (message.type != 'warning' || !isAppInitiatedAction??)>
                <div class="alerte alerte-${message.type}" role="alert">
                    ${kcSanitize(message.summary)?no_esc}
                </div>
            </#if>

            <#nested "form">

            <#if auth?has_content && auth.showTryAnotherWayLink()>
                <form id="kc-select-try-another-way-form" action="${url.loginAction}" method="post">
                    <input type="hidden" name="tryAnotherWay" value="on"/>
                    <a href="#" id="try-another-way" class="lien"
                       onclick="document.forms['kc-select-try-another-way-form'].requestSubmit();return false;">${msg("doTryAnotherWay")}</a>
                </form>
            </#if>

            <#nested "socialProviders">

            <#if displayInfo>
                <div id="kc-info" class="info"><#nested "info"></div>
            </#if>

            <footer class="pied">
                <#if realm.internationalizationEnabled && locale.supported?size gt 1>
                    <nav class="langues" aria-label="${msg("languages")}">
                        <span>${msg("tahiryLangue")}</span>
                        <#list locale.supported as l>
                            <a href="${l.url}" class="<#if l.languageTag == locale.currentLanguageTag>active</#if>" lang="${l.languageTag}">${l.languageTag?upper_case}</a><#sep><span class="sep">|</span></#sep>
                        </#list>
                    </nav>
                </#if>
                <p class="aide">
                    ${msg("tahiryAide")}
                    <#if properties.lienAide?has_content>
                        <a href="${properties.lienAide}" target="_blank" rel="noopener">${msg("tahiryAideLien")}</a>
                    <#else>
                        <span>${msg("tahiryAideTexte")}</span>
                    </#if>
                </p>
            </footer>

            <@loginFooter.content/>
        </div>
    </main>
</div>
</body>
</html>
</#macro>
