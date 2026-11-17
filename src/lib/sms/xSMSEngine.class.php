<?php
    namespace NAbySy\Lib\Sms ;

use NAbySy\ORM\xORMHelper;
use NAbySy\xNAbySyGS;

    /**
     * Moteur de gestion des Envoies d'SMS.
     * Cette class déclenche des évenements observable avec le nom de class SMS_ENGINE
     * 
     */
    class xSMSEngine{
        public static xNAbySyGS $Main ;
        public static $ListeMessageEnvoie =[];
        public static \NAbySy\ORM\IORM $SmsRS ;
        public static int $NB_TENTATIVE=3;

        public function __construct(xNAbySyGS $NAbySy){
            self::$Main=$NAbySy ;
            xORMHelper::$UseMasterLinkOnNextInit = true;
            self::$SmsRS=new \NAbySy\ORM\xORMHelper(self::$Main,null,self::$Main::GLOBAL_AUTO_CREATE_DBTABLE,'smsenginerpt');
        }

        /**
         * Cette Méthode ajoute un SMS à la file d'envoie
         * @param xMessageSMS $SmsForSend Le message
         * @param string $Erreur Erreur éventuelle.
         * @return bool True quand le message est parfaitement ajouté dans la file.
         */
        public function SendSMS(xMessageSMS &$SmsForSend,&$Erreur=null):bool{
            if ($SmsForSend->URL==''){
                $Erreur="Impossible de traiter la demande sans URL valide.";
                return false ;
            }
            if (isset($SmsForSend)){
                if ($SmsForSend->Expediteur==''){
                    $Erreur="Impossible de traiter la demande sans expéditeur valide.";
                    return false ;
                }                
            }
            if ($SmsForSend->Destinataire==''){
                $Erreur="Impossible de traiter la demande sans Destinataire valide.";
                return false ;
            }
            if ($SmsForSend->Message==''){
                $Erreur="Impossible de traiter la demande sans Message valide.";
                return false ;
            }

            $PrecNb=count(self::$ListeMessageEnvoie);
            self::$ListeMessageEnvoie[]=$SmsForSend ;
            $Nb=count(self::$ListeMessageEnvoie);
            if ($PrecNb<$Nb){
                $SmsForSend->MyRS->DateEnreg=date('Y-m-d');
                $SmsForSend->MyRS->HeureEnreg=date('H:i:s');
                $SmsForSend->MyRS->Etat=$SmsForSend::SMS_EN_ATTENTE ;
                $SmsForSend->MyRS->Expediteur=$SmsForSend->Expediteur ;
                $SmsForSend->MyRS->Destinataire=$SmsForSend->Destinataire ;
                $SmsForSend->MyRS->URL=$SmsForSend->URL ;
                $SmsForSend->MyRS->TextMessage=$SmsForSend->Message ;
                $SmsForSend->MyRS->TextReponse='';
                $SmsForSend->MyRS->NbTentative=0 ;
                // [CORRECTIF 2026-10-25] l'en-tête est stocké en texte JSON (chemin Sonatel : tableau vide par défaut)
                $SmsForSend->MyRS->HttpHeader=is_string($SmsForSend->HttpHeader) ? $SmsForSend->HttpHeader : json_encode($SmsForSend->HttpHeader ?? []) ;
                /*var_dump($SmsForSend);
                exit ;
                */
                $SmsForSend->Enregistrer();
                // [CORRECTIF 2026-10-25] Envoi immédiat si aucun observateur ne l'a fait pendant l'enregistrement
                // (les SMS restaient sinon « SMS_EN_ATTENTE » : aucune tâche ne reprend la file dans l'API).
                self::EnvoyerSiEnAttente($SmsForSend);
                return true ;
            }
            $Erreur='Erreur inconnue.';
            return false ;
        }

        /**
         * [AJOUT 2026-10-25] Envoie tout de suite un SMS resté « SMS_EN_ATTENTE » après son enregistrement.
         * Si un observateur l'a déjà envoyé (état changé), rien n'est fait : pas de double envoi.
         */
        public static function EnvoyerSiEnAttente(xMessageSMS $Msg):bool{
            if ((int)$Msg->IdEnvoie <= 0){
                return false;
            }
            $Ligne = new \NAbySy\ORM\xORMHelper(self::$Main, (int)$Msg->IdEnvoie, false, 'smsenginerpt');
            if ((string)$Ligne->Etat !== xMessageSMS::SMS_EN_ATTENTE){
                return true;
            }
            $Reponse = self::EnvoyerMessage($Msg);
            $TxErr = '';
            $Ok = $Msg->TraiterReponse($Reponse, $TxErr);
            if ($Ok){
                $Msg->MyRS->Etat = xMessageSMS::SMS_ENVOYE;
                $Msg->MyRS->DateEnvoie = date('Y-m-d');
                $Msg->MyRS->HeureEnvoie = date('H:i:s');
            }else{
                $Msg->MyRS->Etat = xMessageSMS::SMS_NON_ENVOYE;
                $Msg->MyRS->NbTentative = (int)$Msg->MyRS->NbTentative + 1;
                if (trim((string)$Msg->MyRS->TextErreur) === ''){
                    $Msg->MyRS->TextErreur = $Reponse !== '' ? $Reponse : ($TxErr !== '' ? $TxErr : 'Aucune réponse du fournisseur SMS');
                }
                self::$Main::$Log->Write("SMS non envoyé à ".$Msg->Destinataire." : ".$Msg->MyRS->TextErreur);
            }
            $Msg->MyRS->Enregistrer();
            return $Ok;
        }

        /**
         * [AJOUT 2026-10-25] Envoie un message au fournisseur et renvoie sa réponse brute.
         * Passerelle Sonatel (api.orangesmspro.sn) : authentification HTTP Basic « login:token »
         * et paramètres signés (token, timestamp, key…) envoyés dans le corps POST, recalculés au moment de l'envoi.
         * Sans l'authentification Basic, la passerelle répond « HTTP ERROR 401 Unauthorized ».
         */
        public static function EnvoyerMessage(xMessageSMS $Msg):string{
            $Operateur = $Msg->OSmsDLR ?? null;
            if ($Operateur instanceof xSMSOrange && xSMSOrange::$useSonatelProvider){
                $Params = $Operateur->GetQueryParameters($Msg);
                return (string)self::EnvoieRequeteteAvecAuth($Msg->URL, (string)xSMSOrange::$SonatelSMSLogin, (string)xSMSOrange::$SonatelToken, [], null, CURLOPT_POST, http_build_query($Params));
            }
            $Entetes = $Msg->HttpHeader ?? [];
            if (is_string($Entetes)){
                $Entetes = json_decode($Entetes, true) ?: [];
            }elseif (is_object($Entetes)){
                $Entetes = (array)$Entetes;
            }
            return (string)self::EnvoieRequette($Msg->URL, (array)$Msg->Paramtres, array_values((array)$Entetes), CURLOPT_POST, (string)$Msg->Message);
        }

        public static function TraiterFileEnvoie(){
            if (!isset(self::$ListeMessageEnvoie)){return ;};

            //On retire les messages deja envoyés.
            $NewListe=[] ;
            $ListeNbEssaiDepassé=[];
            $Msg=new xMessageSMS(self::$Main);

            foreach (self::$ListeMessageEnvoie as $Message){
                $Message->Refresh();
                if (!$Message->DejaEnvoyee()){
                    if ($Message->MyRS->Etat==xMessageSMS::SMS_NON_ENVOYE){
                        if ($Message->NbTentative<self::$NB_TENTATIVE){
                            $Message->MyRS->Etat=$Message::SMS_EN_ATTENTE ;
                            $NewListe[]=$Message ;                        
                        }else{
                            //Le message a dépassé la tentative d'envoie
                            $Message->MyRS->Etat=xMessageSMS::ERR_ENVOIE ;
                            $ListeNbEssaiDepassé[]=$Message ;
                        }  
                        $Message->Enregistrer() ; 
                    }
                                    
                }
                
            }

            self::$ListeMessageEnvoie=$NewListe ;

            //Déclanchement des évènements d'envoie échoué après NB_TENTATIVE
            if (count($ListeNbEssaiDepassé)){
                $ClassName="SMS_ENGINE" ;
                if ($pos = strrpos($ClassName, '\\')) {
                    $ClassName= substr($ClassName, $pos + 1);
                }         
                self::$Main::RaiseEvent($ClassName,xMessageSMS::ERR_ENVOIE,$ListeNbEssaiDepassé);
            }

        }


         /**
         * Fonction permettant l'envoie de requette à un serveur web distant
         * @param string $url : le site internet ciblé
         * @param array $ListeParametre : liste des paramètres a envoiyer sous la forme de tableau de pair de donnée
         * @param array $Headers : Liste d'éventuel paramètre header
         * @param CURLOPT_POST|null Envoie les données via le paramètre POST au lieu de GET
         * exemple: array('name' => 'Robert', 'id' => '1')
         * 
         * @return string : reponse obtenue du serveur.
         */
        public static function EnvoieRequette($url, $ListeParametre=[],array $Headers=null,$Method=CURLOPT_POST,$BodyData=''):string{
            
            $ch = curl_init() ;
            if (isset($ListeParametre)){
                if (count($ListeParametre)){
                    $postdata = http_build_query($ListeParametre);
                    $url .= "?" . $postdata;
                }
            }
           
            curl_setopt($ch,CURLOPT_URL, $url);
            if ($Method==CURLOPT_POST){
                curl_setopt($ch,CURLOPT_POST, true);
                curl_setopt($ch,CURLOPT_POSTFIELDS, $BodyData);
            }else{
                curl_setopt($ch,CURLOPT_HTTPGET, true);
            }
            
            curl_setopt($ch,CURLOPT_RETURNTRANSFER, true);

            if (isset($Headers)){
                curl_setopt($ch, CURLOPT_HTTPHEADER,$Headers);
            }

            //Delais pour l'établissement de la connexion (20sec)
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 20); 

            //Delais maximum du script CURL dans sa globalité (2mn)
            curl_setopt($ch, CURLOPT_TIMEOUT, 120);

            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);

            $NAbySyVersion='NAbySy/'.self::$Main->MODULE->Version ;
            curl_setopt($ch, CURLOPT_USERAGENT, $NAbySyVersion);

            curl_setopt($ch,CURLINFO_HEADER_OUT,true);

            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

            $result = curl_exec($ch);
            //var_dump($result);
            $EnteteEnvoie=curl_getinfo($ch,CURLINFO_HEADER_OUT ) ;
            //var_dump($EnteteEnvoie);
            //var_dump($BodyData);
            if (curl_errno($ch)) {
                $result = curl_error($ch).'<>'.$result;
            }else{
                $info = curl_getinfo($ch);
                //var_dump($info);
            }
            //var_dump($result);
            return $result ;
        }

        public static function EnvoieRequeteteAvecAuth($url, string $login, string $pwd, $ListeParametre=[],
        $HttpHeader = null, $Method=CURLOPT_POST, string $BodyData=''):string{
            //echo "Debut d'envoie de la requete...</br>" ;
            
            if (isset($ListeParametre)){
                if (count($ListeParametre)){
                    $postdata = http_build_query($ListeParametre);
                }
            }
            //var_dump($BodyData);
            //exit;

            $TxDeb=__FILE__." Ligne: ".__LINE__." Parametre Requette SMS vers ".$url." : " . json_encode($ListeParametre) ;
            //var_dump($TxDeb);
            //self::$Main::$Log->AddToLog(__FILE__." Ligne: ".__LINE__." Parametre Requette SMS vers ".$url." : " . json_encode($ListeParametre));
           
            $ch = curl_init() ;
            curl_setopt($ch,CURLOPT_URL, $url);
            if ($Method==CURLOPT_POST){
                curl_setopt($ch,CURLOPT_POST, true);
                curl_setopt($ch,CURLOPT_POSTFIELDS, $BodyData);
            }else{
                $url .= "?" . $postdata;
                curl_setopt($ch,CURLOPT_HTTPGET, true);
            }
            
            curl_setopt($ch,CURLOPT_RETURNTRANSFER, true);

            if (isset($Headers)){
                curl_setopt($ch, CURLOPT_HTTPHEADER,$Headers);
            }

            //Delais pour l'établissement de la connexion (20sec)
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 20); 

            //Delais maximum du script CURL dans sa globalité (2mn)
            curl_setopt($ch, CURLOPT_TIMEOUT, 120);

            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);

            $NAbySyVersion='NAbySy/'.self::$Main->MODULE->Version ;
            curl_setopt($ch, CURLOPT_USERAGENT, $NAbySyVersion);

            curl_setopt($ch,CURLINFO_HEADER_OUT,true);

            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

            curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
            curl_setopt($ch, CURLOPT_USERPWD, "$login:$pwd");
            //echo $url."</br>";
            //var_dump($ch);
            //exit;
            $result = curl_exec($ch);
            //var_dump($result);
            //self::$Main::$Log->AddToLog(__FILE__." Ligne: ".__LINE__." CURL SMS Reponse ".$url." : " . $result);
            $EnteteEnvoie=curl_getinfo($ch,CURLINFO_HEADER_OUT ) ;
            //self::$Main::$Log->AddToLog(__FILE__." Ligne: ".__LINE__." CURL SMS Entete Envoie ".json_encode($EnteteEnvoie));
            //var_dump($EnteteEnvoie);
            //var_dump($BodyData);
            if (curl_errno($ch)) {
                $result = curl_error($ch).'<>'.$result;
                self::$Main::$Log->AddToLog(__FILE__." Ligne: ".__LINE__." ERR SMS : " . $result);
                // [CORRECTIF 2026-10-25] var_dump retiré : il cassait la réponse JSON de l'API
            }else{
                $info = curl_getinfo($ch);
                //var_dump($info);
                //self::$Main::$Log->AddToLog(__FILE__." Ligne: ".__LINE__." CURL SMS Info Retour ".json_encode($info));
                if((int)$info['http_code'] == 404){
                    //echo "<p>ERREUR TROUVEE: " . $info['http_code'] . "</p></br>" ;
                    self::$Main::$Log->AddToLog(__FILE__." Ligne: ".__LINE__." CURL SMS Erreurr ".json_encode($info));
                    //exit;
                }elseif((int)$info['http_code'] == 404){
                    self::$Main::$Log->AddToLog(__FILE__." Ligne: ".__LINE__." CURL SMS Envoyé correctement ".json_encode($info));
                }
            }
            //var_dump($result);
            return $result ;
        }

        public static function EnvoieRequeteteAvecAuth2($uri, string $login, string $pwd, $ListeParametre=[],
            $HttpHeader = null, string $MethodePostOrGet='POST', string $Message=''){
            // try {
            //     $response = null;
            //     var_dump($ListeParametre);
            //     if($MethodePostOrGet !=='POST'){
                    
            //         try {
            //             $uri .="?" ;
            //             foreach($ListeParametre as $key => $valeur){
            //                 $uri .= $key . "=" . $valeur . "&";
            //             }
            //             $response = \Httpful\Request::get($uri)
            //             ->authenticateWith($login, $pwd)
            //             ->send() ;
            //         } catch (\Throwable $th) {
            //             throw $th;
            //         }
            //     }else{
            //         try {
            //             $response = \Httpful\Request::post($uri)
            //         ->authenticateWith($login, $pwd)
            //         ->body(http_build_query($ListeParametre))
            //         ->send() ;
            //         } catch (\Throwable $th) {
            //             throw $th;
            //         }
            //         echo "La reponse POST: </br>" ;
            //         var_dump($response);
            //     }
            //     self::$Main::$Log->AddToLog(__FILE__." Func:".__FUNCTION__." Ligne ".__LINE__.": Reponse API: ".json_encode($response));
            //     //Traiter les reponses

            //     return $response ;
            //     /************************** */
            // } catch (\Throwable $th) {
            //     self::$Main::$Log->Write(__FILE__." Ligne ".__LINE__.": Erreur: ".json_encode($th->getMessage()));
            //     throw $th;
            //     return false;
            // }
            
            return true;
        }

    }


?>