<?php
/**
 * @file xNAbySyRequestSanitizer.class.php
 * xNAbySyRequestSanitizer : outils de lecture et de protection des saisies HTTP (anti-injection SQL, validation).
 * Intégrée au framework NAbySyGS (reprise de la classe xSaisie de PAMServiceCloudSubsribe, 30/Sep/2026).
 * Chargée par nabysy.php : disponible dans tous les projets via `use NAbySy\xNAbySyRequestSanitizer;`.
 * Aucune dépendance au-delà de xNAbySyGS::$db_link.
 * Date: 29/Nov/2026
 * Version: 1.0.0
 */
    namespace NAbySy ;

    class xNAbySyRequestSanitizer {

        /**
         * Protège une valeur destinée à être placée entre quotes dans une requête SQL.
         * Exemple : "Email like '".xNAbySyRequestSanitizer::Sql($Email)."'"
         */
        public static function Sql(?string $Valeur): string {
            if ($Valeur === null) {
                return '';
            }
            return xNAbySyGS::$db_link->real_escape_string($Valeur);
        }

        /**
         * Protège une valeur utilisée dans un LIKE : échappe aussi % et _
         * Exemple : "RaisonSocial like '%".xNAbySyRequestSanitizer::Like($Tx)."%'"
         */
        public static function Like(?string $Valeur): string {
            $V = self::Sql($Valeur);
            return str_replace(['%', '_'], ['\\%', '\\_'], $V);
        }

        /** Retourne la valeur texte d'un paramètre (trim + longueur max), ou $Defaut si absente. */
        public static function Texte(array $PARAM, string $Cle, int $LongueurMax = 255, ?string $Defaut = null): ?string {
            $V = self::Lire($PARAM, $Cle);
            if ($V === null || is_array($V)) {
                return $Defaut;
            }
            $V = trim((string)$V);
            if ($LongueurMax > 0 && mb_strlen($V) > $LongueurMax) {
                $V = mb_substr($V, 0, $LongueurMax);
            }
            return $V;
        }

        /** Retourne un entier, ou $Defaut si absent / non numérique. */
        public static function Entier(array $PARAM, string $Cle, ?int $Defaut = null): ?int {
            $V = self::Lire($PARAM, $Cle);
            if ($V === null || $V === '' || !is_numeric($V)) {
                return $Defaut;
            }
            return (int)$V;
        }

        /** Retourne 1 ou 0 (accepte 1/0, true/false, oui/non, on/off). $Defaut si absent. */
        public static function Booleen(array $PARAM, string $Cle, ?int $Defaut = null): ?int {
            $V = self::Lire($PARAM, $Cle);
            if ($V === null || $V === '') {
                return $Defaut;
            }
            $V = strtolower(trim((string)$V));
            return in_array($V, ['1', 'true', 'oui', 'on', 'yes'], true) ? 1 : 0;
        }

        /** Retourne un code normalisé : MAJUSCULES, lettres/chiffres/_ uniquement. */
        public static function Code(array $PARAM, string $Cle, int $LongueurMax = 30, ?string $Defaut = null): ?string {
            $V = self::Texte($PARAM, $Cle, 0);
            if ($V === null || $V === '') {
                return $Defaut;
            }
            $V = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '_', $V));
            return substr($V, 0, $LongueurMax);
        }

        /** Retourne l'email en minuscules s'il est valide, sinon null. */
        public static function Email(array $PARAM, string $Cle): ?string {
            $V = self::Texte($PARAM, $Cle, 150);
            if ($V === null || $V === '') {
                return null;
            }
            $V = strtolower($V);
            return filter_var($V, FILTER_VALIDATE_EMAIL) ? $V : null;
        }

        /** Vérifie qu'une valeur fait partie d'une liste autorisée (insensible à la casse). */
        public static function DansListe(?string $Valeur, array $ListeAutorisee): ?string {
            if ($Valeur === null) {
                return null;
            }
            foreach ($ListeAutorisee as $Autorise) {
                if (strtoupper($Valeur) === strtoupper($Autorise)) {
                    return $Autorise;
                }
            }
            return null;
        }

        /** Lecture d'un paramètre sans tenir compte de la casse de la clé. */
        public static function Lire(array $PARAM, string $Cle) {
            if (array_key_exists($Cle, $PARAM)) {
                return $PARAM[$Cle];
            }
            $CleMaj = strtoupper($Cle);
            foreach ($PARAM as $K => $V) {
                if (strtoupper((string)$K) === $CleMaj) {
                    return $V;
                }
            }
            return null;
        }

        /** Génère un jeton aléatoire hexadécimal (pour liens de confirmation, etc.) */
        public static function Jeton(int $NbOctets = 32): string {
            return bin2hex(random_bytes($NbOctets));
        }

        /** Génère un mot de passe lisible (sans caractères ambigus). */
        public static function MotDePasse(int $Longueur = 10): string {
            $Car = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
            $Mdp = '';
            $Max = strlen($Car) - 1;
            for ($i = 0; $i < $Longueur; $i++) {
                $Mdp .= $Car[random_int(0, $Max)];
            }
            return $Mdp;
        }
    }
?>