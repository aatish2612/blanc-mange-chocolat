#!/bin/sh
# Démo : crée une partie de 3 invités et fait signaler une carte.
#
#   sh no-code/n8n/demo-signalement.sh      -> 3 signalements : n8n masque la carte tout seul
#   sh no-code/n8n/demo-signalement.sh 1    -> 1 signalement : la carte attend dans l'outil de modération
#
# À lancer depuis la racine du dépôt, projet démarré avec --profile n8n.
set -eu

NB=${1:-3}
API="http://localhost:$(grep '^API_PORT=' .env | cut -d= -f2)/api"

# Envoie une requête JSON : appel MÉTHODE chemin jeton corps
appel() {
    curl -sS --fail-with-body -X "$1" "$API$2" -H 'Content-Type: application/json' -H "Authorization: Bearer $3" -d "$4"
}
sql() {
    docker compose exec -T db sh -c 'psql -X -q -tA -U "$POSTGRES_USER" -d "$POSTGRES_DB"'
}

SUFFIXE=$(date +%s | tail -c 6)
JETONS=""
for i in 1 2 3; do
    # Réponse gardée d'abord dans une variable : derrière un « | », une erreur de curl passerait inaperçue.
    reponse=$(appel POST /auth/guest "" "{\"pseudo\":\"demo${SUFFIXE}_$i\"}")
    jeton=$(echo "$reponse" | sed 's/.*"token":"\([^"]*\)".*/\1/')
    if [ "$i" = 1 ]; then
        reponse=$(appel POST /rooms "$jeton" '{"nom":"Démo n8n","visibilite":"publique","mode":"juge","contenu":"classique","finType":"manches","finValeur":3,"maxJoueurs":3}')
        ROOM=$(echo "$reponse" | sed 's/^{"id":\([0-9]*\).*/\1/')
    else
        appel POST "/rooms/$ROOM/join" "$jeton" '{}' > /dev/null
    fi
    JETONS="$JETONS $jeton"
done

# Une carte ajoutée à la main : pas besoin de jouer une partie, et aucune vraie carte du jeu n'est retirée.
CARTE=$(echo "INSERT INTO carte (room_id, couleur, texte) VALUES ($ROOM, 'blanche', 'Une carte de démonstration') RETURNING id" | sql)

n=0
for jeton in $JETONS; do
    [ "$n" -lt "$NB" ] || break
    appel POST "/cards/$CARTE/reports" "$jeton" '{"motif":"haineux"}' > /dev/null
    n=$((n + 1))
done
echo "Carte n° $CARTE signalée $n fois. Attente de n8n (5 s)..."
sleep 5
echo "SELECT CASE WHEN active THEN 'Carte encore visible dans le jeu' ELSE 'Carte masquée' END FROM carte WHERE id = $CARTE" | sql
