<?php
/**
 * @file xNAbySyActionDoc.class.php
 * xNAbySyActionDoc : documentation des actions (routes par paramètre « Action »).
 *
 * Les actions sont lues dans le code des fichiers d'actions, sans les exécuter :
 *  - les « case 'NOM': » des fichiers *_action.php (framework et application hôte) ;
 *  - les balises @action des commentaires de documentation (/** … *\/) de ces fichiers.
 *
 * Modèle de balise (un bloc par action, dans l'en-tête du fichier d'actions) :
 *
 *   @action GET_PRODUIT
 *     Public: VRAI
 *     Acces: connecté
 *     Params: IdProduit, CODEBAR, nomrech|DESIGNATION, POSDEBUT, NBLIGNE
 *     Retour: liste d'articles
 *     Alias: ANCIEN_NOM
 *     Description: Recherche d'articles par ID, code-barre ou libellé
 *
 * Règles :
 *  - Public : VRAI/OUI/1/TRUE (publiée) ou FAUX/NON/0/FALSE. Absente ou action sans balise : privée.
 *  - Seules les actions publiques sont publiées, sauf Liste(true) (ex. option de la CLI).
 *  - Le chemin du fichier (Fichier) n'est pas publié, sauf Liste(…, true) : la documentation peut être partagée avec des tiers.
 *  - Une action de l'application hôte remplace l'action du framework de même nom : celle du framework n'est pas listée.
 *  - Une balise sans « case » correspondant est listée (ex. ancien nom traduit par l'application).
 *  - Params : liste séparée par des virgules ; « * » après le nom = obligatoire ; texte entre parenthèses = note.
 *  - Une ligne sans « Clé: » connue prolonge la valeur précédente ; une ligne vide ou une autre balise (@…) termine le bloc.
 *  - Alias : autres noms acceptés (texte libre, séparés par des virgules), affichés seulement.
 *  - « @action-detection NON » dans un commentaire du fichier : les « case » de ce fichier sont ignorés,
 *    seules ses balises @action comptent (fichier dont le switch ne porte pas sur le nom complet de l'action).
 *
 * Date: 01/Dec/2026
 * Version: 1.0.0
 */
    namespace NAbySy ;

    class xNAbySyActionDoc {

        /** Clés reconnues dans une balise @action (minuscules, sans accents) → nom dans la réponse */
        private const CLES = [
            'public' => 'Public', 'acces' => 'Acces', 'params' => 'Params', 'parametres' => 'Params',
            'retour' => 'Retour', 'alias' => 'Alias', 'description' => 'Description',
        ];

        /**
         * Liste des actions documentées.
         * @param bool $AvecPrivees Vrai : inclut les actions privées et non balisées (ex. CLI koro)
         * @param bool $AvecFichier Vrai : ajoute le chemin du fichier d'actions (Fichier), usage interne seulement (ex. CLI koro)
         * @return array Lignes triées par module puis par action :
         *  [Action, Origine (hote|framework), Module, (Fichier), Public, Documentee, Detectee, Acces, Params, Parametres, Retour, Alias, Description]
         */
        public static function Liste(bool $AvecPrivees = false, bool $AvecFichier = false): array {
            $Hote = self::ActionsDesSources(self::SourcesHote(), 'hote');
            $Framework = self::ActionsDesSources(self::SourcesFramework(), 'framework');
            // L'application hôte remplace le framework : même nom d'action (les Alias, souvent limités aux anciennes adresses, ne comptent pas)
            $NomsHote = [];
            foreach ($Hote as $A) {
                $NomsHote[strtoupper($A['Action'])] = true;
            }
            foreach ($Framework as $Cle => $A) {
                if (isset($NomsHote[$Cle])) { unset($Framework[$Cle]); }
            }
            $Liste = array_values(array_merge($Framework, $Hote));
            if (!$AvecPrivees) {
                $Liste = array_values(array_filter($Liste, fn($A) => $A['Public']));
            }
            usort($Liste, fn($a, $b) => [$a['Origine'], $a['Module'], $a['Action']] <=> [$b['Origine'], $b['Module'], $b['Action']]);
            if (!$AvecFichier) {
                // Documentation partageable : pas de chemin interne
                $Liste = array_map(function ($A) { unset($A['Fichier']); return $A; }, $Liste);
            }
            return $Liste;
        }

        /** Dossiers d'actions de l'application hôte (mêmes sources que gs_api.php) */
        public static function SourcesHote(): array {
            return [['gs', xNAbySyGS::ModuleGSHostFolder() . DIRECTORY_SEPARATOR], ['mod', xNAbySyGS::CurrentFolder(true) . "moduleExterne/"]];
        }

        /** Dossiers d'actions du framework (mêmes sources que gs_api.php) */
        public static function SourcesFramework(): array {
            return [['gs', xNAbySyGS::ModuleGSFolder() . DIRECTORY_SEPARATOR], ['mod', xNAbySyGS::CurrentFolder() . "moduleExterne/"]];
        }

        /**
         * Fichiers d'actions d'un ensemble de sources : gs/<dossier>/<dossier>_action.php et moduleExterne/<module>/*_action.php
         * @return array [[chemin, module], …]
         */
        public static function FichiersActions(array $Sources): array {
            $Fichiers = [];
            foreach ($Sources as [$Type, $Rep]) {
                $Rep = str_replace('\\', DIRECTORY_SEPARATOR, $Rep);
                if (!is_dir($Rep)) { continue; }
                foreach ((scandir($Rep) ?: []) as $Dos) {
                    if ($Dos === '.' || $Dos === '..' || $Dos === 'Thumbs.db' || !is_dir($Rep . $Dos)) { continue; }
                    if ($Type === 'gs') {
                        $F = $Rep . $Dos . DIRECTORY_SEPARATOR . $Dos . '_action.php';
                        if (is_file($F)) { $Fichiers[] = [$F, $Dos]; }
                        continue;
                    }
                    foreach ((scandir($Rep . $Dos) ?: []) as $Fic) {
                        if (str_ends_with($Fic, '_action.php') && is_file($Rep . $Dos . DIRECTORY_SEPARATOR . $Fic)) {
                            $Fichiers[] = [$Rep . $Dos . DIRECTORY_SEPARATOR . $Fic, $Dos];
                        }
                    }
                }
            }
            return $Fichiers;
        }

        /** Actions de toutes les sources, indexées par nom en majuscules (la première rencontrée est gardée) */
        private static function ActionsDesSources(array $Sources, string $Origine): array {
            $Racine = $Origine === 'hote' ? xNAbySyGS::CurrentFolder(true) : xNAbySyGS::CurrentFolder();
            $Racine = str_replace('\\', '/', $Racine);
            $Actions = [];
            foreach (self::FichiersActions($Sources) as [$F, $Module]) {
                $Relatif = str_replace('\\', '/', $F);
                if ($Racine !== '' && str_starts_with($Relatif, $Racine)) {
                    $Relatif = ltrim(substr($Relatif, strlen($Racine)), '/');
                }
                foreach (self::AnalyserFichier($F) as $A) {
                    $Cle = strtoupper($A['Action']);
                    if (isset($Actions[$Cle])) { continue; }
                    $Actions[$Cle] = ['Action' => $A['Action'], 'Origine' => $Origine, 'Module' => $Module, 'Fichier' => $Relatif] + $A;
                }
            }
            return $Actions;
        }

        /**
         * Actions d'un fichier : « case » détectés et balises @action, fusionnés par nom.
         * @return array [[Action, Public, Documentee, Detectee, Acces, Params, Parametres, Retour, Alias, Description], …]
         */
        public static function AnalyserFichier(string $Fichier): array {
            $Code = @file_get_contents($Fichier);
            if ($Code === false || $Code === '') { return []; }
            $Jetons = @token_get_all($Code);
            $Cases = [];
            $Balises = [];
            $Detection = true;
            $Nb = count($Jetons);
            for ($i = 0; $i < $Nb; $i++) {
                if (!is_array($Jetons[$i])) { continue; }
                if ($Jetons[$i][0] === T_DOC_COMMENT) {
                    if (preg_match('/@action-detection\s+(NON|FAUX|0|FALSE|NO)\b/iu', $Jetons[$i][1])) { $Detection = false; }
                    foreach (self::AnalyserCommentaire($Jetons[$i][1]) as $B) {
                        $Balises[strtoupper($B['Action'])] = $B;
                    }
                    continue;
                }
                if ($Jetons[$i][0] !== T_CASE) { continue; }
                $j = $i + 1;
                while ($j < $Nb && is_array($Jetons[$j]) && in_array($Jetons[$j][0], [T_WHITESPACE, T_COMMENT], true)) { $j++; }
                if ($j < $Nb && is_array($Jetons[$j]) && $Jetons[$j][0] === T_CONSTANT_ENCAPSED_STRING) {
                    $Nom = stripcslashes(substr($Jetons[$j][1], 1, -1));
                    if ($Nom !== '' && !isset($Cases[strtoupper($Nom)])) { $Cases[strtoupper($Nom)] = $Nom; }
                }
            }
            if (!$Detection) { $Cases = []; }
            $Resultat = [];
            foreach ($Balises as $Cle => $B) {
                $B['Detectee'] = isset($Cases[$Cle]);
                $Resultat[$Cle] = $B;
            }
            foreach ($Cases as $Cle => $Nom) {
                if (isset($Resultat[$Cle])) { continue; }
                $Resultat[$Cle] = array_merge(self::Vide($Nom), ['Detectee' => true]);
            }
            return array_values($Resultat);
        }

        /** Balises @action d'un commentaire de documentation */
        public static function AnalyserCommentaire(string $Commentaire): array {
            $Lignes = preg_split('/\R/u', $Commentaire);
            $Balises = [];
            $Courante = null;
            $CleCourante = null;
            foreach ($Lignes as $L) {
                // retire « /** », « */ » et l'étoile de début de ligne
                $L = preg_replace('#^\s*/\*\*|\*/\s*$#u', '', $L);
                $L = preg_replace('#^\s*\*\s?#u', '', $L);
                $T = trim($L);
                if (preg_match('/^@action\s+([A-Za-z0-9_\-\.]+)\s*(.*)$/u', $T, $M) && !str_starts_with($T, '@action-')) {
                    if ($Courante !== null) { $Balises[] = self::Finir($Courante); }
                    $Courante = array_merge(self::Vide($M[1]), ['Documentee' => true]);
                    $CleCourante = 'Description';
                    if (trim($M[2]) !== '') { $Courante['Description'] = trim($M[2]); }
                    continue;
                }
                if ($Courante === null) { continue; }
                if (str_starts_with($T, '@')) {         // autre balise : fin du bloc
                    $Balises[] = self::Finir($Courante);
                    $Courante = null;
                    continue;
                }
                if ($T === '') {                        // ligne vide : fin du bloc
                    $Balises[] = self::Finir($Courante);
                    $Courante = null;
                    continue;
                }
                if (preg_match('/^([\p{L}]+)\s*:\s*(.*)$/u', $T, $M)) {
                    $Norm = self::SansAccents(mb_strtolower($M[1], 'UTF-8'));
                    if (isset(self::CLES[$Norm])) {
                        $CleCourante = self::CLES[$Norm];
                        $Courante['_' . $CleCourante] = trim(($Courante['_' . $CleCourante] ?? '') . ' ' . trim($M[2]));
                        continue;
                    }
                }
                // ligne de suite : prolonge la valeur précédente
                $Courante['_' . $CleCourante] = trim(($Courante['_' . $CleCourante] ?? '') . ' ' . $T);
            }
            if ($Courante !== null) { $Balises[] = self::Finir($Courante); }
            return $Balises;
        }

        private static function Vide(string $Nom): array {
            return ['Action' => $Nom, 'Public' => false, 'Documentee' => false, 'Detectee' => false, 'Acces' => '', 'Params' => '',
                'Parametres' => [], 'Retour' => '', 'Alias' => [], 'Description' => ''];
        }

        /** Transforme les valeurs brutes d'un bloc en champs typés */
        private static function Finir(array $B): array {
            foreach (['Acces', 'Params', 'Retour', 'Description'] as $K) {
                if (isset($B['_' . $K])) { $B[$K] = trim(($K === 'Description' && $B[$K] !== '' ? $B[$K] . ' ' : '') . $B['_' . $K]); }
            }
            if (isset($B['_Public'])) {
                $B['Public'] = in_array(strtoupper(self::SansAccents(trim($B['_Public']))), ['VRAI', 'OUI', '1', 'TRUE', 'YES'], true);
            }
            if (isset($B['_Alias'])) {
                $B['Alias'] = array_values(array_filter(array_map('trim', explode(',', $B['_Alias'])), fn($v) => $v !== ''));
            }
            $B['Parametres'] = self::AnalyserParams($B['Params']);
            foreach (array_keys($B) as $K) {
                if (str_starts_with($K, '_')) { unset($B[$K]); }
            }
            return $B;
        }

        /**
         * « IDFACTURE*, IDCLIENT (client en compte), LIGNES* (JSON […]) » → [[Nom, Obligatoire, Note], …]
         * Les virgules entre parenthèses ou crochets ne séparent pas les paramètres.
         */
        public static function AnalyserParams(string $Params): array {
            $Morceaux = [];
            $Prof = 0;
            $Cour = '';
            foreach (preg_split('//u', $Params, -1, PREG_SPLIT_NO_EMPTY) as $C) {
                if ($C === '(' || $C === '[' || $C === '{') { $Prof++; }
                if ($C === ')' || $C === ']' || $C === '}') { $Prof = max(0, $Prof - 1); }
                if ($C === ',' && $Prof === 0) { $Morceaux[] = $Cour; $Cour = ''; continue; }
                $Cour .= $C;
            }
            $Morceaux[] = $Cour;
            $Liste = [];
            foreach ($Morceaux as $M) {
                $M = trim($M);
                if ($M === '' || !preg_match('/^([A-Za-z0-9_\|\.\[\]]+)(\*?)\s*(.*)$/u', $M, $R)) {
                    if ($M !== '') { $Liste[] = ['Nom' => $M, 'Obligatoire' => false, 'Note' => '']; }
                    continue;
                }
                $Note = trim($R[3]);
                if (str_starts_with($Note, '(') && str_ends_with($Note, ')')) { $Note = trim(substr($Note, 1, -1)); }
                $Liste[] = ['Nom' => $R[1], 'Obligatoire' => $R[2] === '*', 'Note' => $Note];
            }
            return $Liste;
        }

        private static function SansAccents(string $T): string {
            return strtr($T, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'â' => 'a', 'î' => 'i', 'ô' => 'o', 'û' => 'u', 'ù' => 'u', 'ç' => 'c',
                'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'À' => 'A']);
        }
    }
?>
