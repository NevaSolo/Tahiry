#!/usr/bin/env python3
"""
Prépare le realm Keycloak de production à partir du realm versionné (auth/realms/tahiry-realm.json),
qui contient des comptes de démo, des mots de passe et des secrets de développement.

  python3 infra/production/keycloak/preparer-realm.py --domaine tahiry.mg --gmail compte@gmail.com

Résultat : infra/production/keycloak/import/tahiry-realm.json (ignoré par git), importé au premier
démarrage de Keycloak. Le script :
  - retire tous les comptes, sauf les comptes techniques (service-account-…) ;
  - remplace les adresses localhost par https://portail.<domaine> et https://recouvrement.<domaine> ;
  - tire au hasard de nouveaux secrets pour les clients et les affiche (à recopier dans les .env) ;
  - règle l'envoi d'e-mails sur Gmail (le mot de passe d'application est demandé, jamais écrit en argument).
"""
import argparse
import getpass
import json
import secrets
from pathlib import Path

RACINE = Path(__file__).resolve().parents[3]
SOURCE = RACINE / 'auth' / 'realms' / 'tahiry-realm.json'
CIBLE = Path(__file__).resolve().parent / 'import' / 'tahiry-realm.json'

PORTS = {'8100': 'portail', '8101': 'recouvrement'}


def remplacer_urls(valeur, domaine):
    """Remplace récursivement http://localhost:810x par l'adresse publique correspondante."""
    if isinstance(valeur, str):
        for port, sous_domaine in PORTS.items():
            valeur = valeur.replace(f'http://localhost:{port}', f'https://{sous_domaine}.{domaine}')
        return valeur
    if isinstance(valeur, list):
        return [remplacer_urls(v, domaine) for v in valeur]
    if isinstance(valeur, dict):
        return {k: remplacer_urls(v, domaine) for k, v in valeur.items()}
    return valeur


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument('--domaine', required=True, help='domaine principal, ex. tahiry.mg')
    parser.add_argument('--gmail', required=True, help="compte Gmail d'envoi, ex. tahiry.notifications@gmail.com")
    args = parser.parse_args()

    mot_de_passe = getpass.getpass("Mot de passe d'application Gmail (16 lettres) : ").replace(' ', '')
    if len(mot_de_passe) != 16:
        raise SystemExit("Un mot de passe d'application Gmail fait 16 lettres.")

    realm = json.loads(SOURCE.read_text(encoding='utf-8'))
    realm = remplacer_urls(realm, args.domaine)

    retires = [u['username'] for u in realm.get('users', []) if not u['username'].startswith('service-account-')]
    realm['users'] = [u for u in realm.get('users', []) if u['username'].startswith('service-account-')]

    nouveaux_secrets = {}
    for client in realm.get('clients', []):
        if client.get('secret') and not client.get('publicClient'):
            client['secret'] = secrets.token_urlsafe(32)
            nouveaux_secrets[client['clientId']] = client['secret']

    realm['smtpServer'] = {
        'host': 'smtp.gmail.com',
        'port': '587',
        'starttls': 'true',
        'ssl': 'false',
        'auth': 'true',
        'user': args.gmail,
        'password': mot_de_passe,
        'from': args.gmail,
        'fromDisplayName': 'Tahiry',
        'replyTo': args.gmail,
    }

    CIBLE.parent.mkdir(parents=True, exist_ok=True)
    CIBLE.write_text(json.dumps(realm, ensure_ascii=False, indent=2), encoding='utf-8')
    CIBLE.chmod(0o600)

    print(f'Realm de production écrit : {CIBLE}')
    print(f"Comptes de démo retirés : {', '.join(retires) or 'aucun'}")
    print('\nNouveaux secrets (à recopier, puis effacer ce terminal) :')
    for client_id, secret in nouveaux_secrets.items():
        variable = {
            'portail': 'portail/.env KEYCLOAK_CLIENT_SECRET',
            'portail-admin': 'portail/.env KEYCLOAK_ADMIN_CLIENT_SECRET',
            'app-recouvrement': 'app-recouvrement/.env KEYCLOAK_CLIENT_SECRET',
        }.get(client_id, '(client non utilisé pour l\'instant)')
        print(f'  {client_id:<20} {secret}   -> {variable}')
    print("\nUne fois Keycloak démarré et le realm importé, supprimez le fichier : il contient le mot de passe Gmail et les secrets.")


if __name__ == '__main__':
    main()
