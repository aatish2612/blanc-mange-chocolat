<?php

declare(strict_types=1);

namespace Demo;

use Framework\Database\Database;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Validation\Validator;

/** Les quatre actions de la liste de tâches. Le SQL reste ici : l'application est trop petite pour un Repository. */
final class TacheController
{
    public function __construct(private readonly Database $db, private readonly Validator $validator)
    {
    }

    public function lister(Request $request): Response
    {
        return Response::json(['taches' => $this->db->fetchAll('SELECT id, titre, faite FROM tache ORDER BY id')]);
    }

    public function creer(Request $request): Response
    {
        // La regex refuse un titre fait seulement d'espaces, et les caractères de contrôle.
        $donnees = $this->validator->validate($request->attribute('body'), [
            'titre' => 'required|string|max:80|regex:/^(?=.*\S)[^\p{Cc}]+$/u',
        ]);
        $tache = $this->db->fetchOne(
            'INSERT INTO tache (titre) VALUES (:titre) RETURNING id, titre, faite',
            ['titre' => trim($donnees['titre'])],
        );

        return Response::json($tache, 201);
    }

    public function cocher(Request $request): Response
    {
        $donnees = $this->validator->validate($request->attribute('body'), ['faite' => 'required|boolean']);
        // PDO transforme false en texte vide, que PostgreSQL refuse : on écrit le mot en entier.
        $this->exiger($this->db->execute(
            'UPDATE tache SET faite = :faite WHERE id = :id',
            ['faite' => $donnees['faite'] ? 'true' : 'false', 'id' => $request->param('id')],
        ));

        return Response::json(['id' => $request->param('id'), 'faite' => $donnees['faite']]);
    }

    public function supprimer(Request $request): Response
    {
        $this->exiger($this->db->execute('DELETE FROM tache WHERE id = :id', ['id' => $request->param('id')]));

        return Response::json(['supprimee' => true]);
    }

    /** Aucune ligne touchée = la tâche n'existe pas (ou plus). */
    private function exiger(int $lignes): void
    {
        if ($lignes === 0) {
            throw new HttpException(404, 'TACHE_INCONNUE', 'Cette tâche n\'existe plus');
        }
    }
}
