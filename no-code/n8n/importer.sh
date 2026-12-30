#!/bin/sh
# Prépare n8n avant son démarrage (service Docker « n8n-import »).
#
#   docker compose --profile n8n up                        -> lancé automatiquement
#   docker compose --profile n8n run --rm n8n-import force -> réimporte les workflows du dépôt
#
# - Les secrets viennent de .env et vont dans le coffre chiffré de n8n (« credentials »),
#   jamais dans les fichiers de workflows. Ils sont remis à jour à chaque démarrage.
# - Les workflows ne sont importés que la première fois : sinon chaque démarrage
#   effacerait les modifications faites dans l'éditeur de n8n.
set -eu

for nom in WEBHOOK_SECRET ADMIN_API_KEY ADMIN_SIGNING_SECRET MODERATION_PASSWORD; do
    eval "valeur=\${$nom:-}"
    if [ -z "$valeur" ]; then
        echo "$nom est vide dans .env : le remplir avant de lancer n8n (openssl rand -hex 32)" >&2
        exit 1
    fi
done

# Fichier temporaire lisible par nous seuls, supprimé même en cas d'erreur.
umask 077
SECRETS=$(mktemp)
trap 'rm -f "$SECRETS"' EXIT

# JSON.stringify (et non un simple « echo ») : un guillemet dans un mot de passe ne casse rien.
node -e '
const e = process.env;
const c = (id, name, type, data) => ({ id, name, type, data });
console.log(JSON.stringify([
  c("bmcCredWebhook01", "BMC - Secret des webhooks", "crypto", { hmacSecret: e.WEBHOOK_SECRET }),
  c("bmcCredSignAdm01", "BMC - Secret de signature admin", "crypto", { hmacSecret: e.ADMIN_SIGNING_SECRET }),
  c("bmcCredAdminKey1", "BMC - Clé admin", "httpHeaderAuth", { name: "X-Admin-Key", value: e.ADMIN_API_KEY }),
  c("bmcCredModerat01", "BMC - Compte modérateur", "httpBasicAuth", { user: e.MODERATION_USER || "moderation", password: e.MODERATION_PASSWORD }),
  c("bmcCredSmtp00001", "BMC - Boîte mail", "smtp", { user: "", password: "", host: "mailpit", port: 1025, secure: false, disableStartTls: true }),
]));
' > "$SECRETS"
n8n import:credentials --input="$SECRETS"

TEMOIN=/home/node/.n8n/bmc-workflows-importes
if [ -f "$TEMOIN" ] && [ "${1:-}" != "force" ]; then
    echo "workflows déjà importés (ajouter « force » pour les remplacer par ceux du dépôt)"
    exit 0
fi

n8n import:workflow --separate --input=/workflows
# Un workflow importé est inactif. Le sous-workflow est publié en premier : les autres en dépendent.
for id in bmcAppelAdmin001 bmcReception0001 bmcRecapLundi001 bmcModeration001; do
    n8n publish:workflow --id="$id"
done
touch "$TEMOIN"
echo "workflows importés et publiés"
