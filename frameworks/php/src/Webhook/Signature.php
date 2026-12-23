<?php

declare(strict_types=1);

namespace Framework\Webhook;

/**
 * Signature HMAC-SHA256 d'un message, avec horodatage contre le rejeu.
 *
 *   signature = "v1=" + hex( HMAC-SHA256(secret, horodatage + "." + message) )
 *
 * - HMAC mélange un secret et un message : sans le secret, impossible de fabriquer
 *   la bonne signature, et changer une seule lettre du message la change entièrement.
 * - L'horodatage (secondes Unix) est DANS le message signé : on ne peut pas le
 *   modifier pour faire passer une vieille requête pour une nouvelle.
 * - Le secret ne voyage jamais : seule la signature est envoyée.
 *
 * Utilisée dans les deux sens : pour signer ce qu'on envoie (WebhookDispatcher)
 * et pour vérifier ce qu'on reçoit (SignedRequestMiddleware).
 */
final class Signature
{
    /** Préfixe de version : permet de changer d'algorithme plus tard sans ambiguïté. */
    public const PREFIX = 'v1=';

    /** Raisons de refus renvoyées par check(). */
    public const MISSING = 'absente';
    public const MALFORMED = 'format';
    public const INVALID = 'invalide';
    public const STALE = 'horodatage';

    public static function sign(string $secret, int $timestamp, string $message): string
    {
        return self::PREFIX . hash_hmac('sha256', $timestamp . '.' . $message, $secret);
    }

    /**
     * Vérifie une signature reçue.
     *
     * @param int $tolerance écart maximal accepté entre l'horodatage reçu et notre heure (secondes)
     * @return string|null null si tout est bon, sinon la raison du refus (constantes ci-dessus)
     */
    public static function check(
        string $secret,
        ?string $timestamp,
        ?string $signature,
        string $message,
        int $now,
        int $tolerance = 300,
    ): ?string {
        // 1. Horodatage : présent, en chiffres, et pas trop loin de notre heure (anti-rejeu).
        if ($timestamp === null || preg_match('/^\d{1,12}$/', $timestamp) !== 1 || abs($now - (int) $timestamp) > $tolerance) {
            return self::STALE;
        }
        // 2. Signature : présente et de la bonne forme (v1= suivi de 64 caractères hexadécimaux).
        if ($signature === null || $signature === '') {
            return self::MISSING;
        }
        if (preg_match('/^v1=[0-9a-f]{64}$/', $signature) !== 1) {
            return self::MALFORMED;
        }
        // 3. On recalcule la signature attendue avec NOTRE copie du secret, puis on compare
        //    en temps constant : hash_equals() met le même temps que les chaînes diffèrent
        //    au 1er ou au dernier caractère (un === s'arrêterait au 1er écart, ce qui se mesure).
        $expected = self::sign($secret, (int) $timestamp, $message);

        return hash_equals($expected, $signature) ? null : self::INVALID;
    }
}
