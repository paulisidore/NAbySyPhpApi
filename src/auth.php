<?php

require __DIR__.'/vendor/autoload.php';

use NAbySy\Lib\Mail\xMailEngine;
use NAbySy\Lib\ModulePaie\IModulePaieManager;
use NAbySy\xAuth;
use NAbySy\xErreur;
use NAbySy\xNAbySyGS;
use NAbySy\xNotification;
use NAbySy\xUser;

    $Login=null ;
    $Password='' ;
    $Token=null;
    $ConnectByToken=false ;

    $nabysy=N::getInstance();
    $BoutId=null;
    if(isset($_REQUEST['IDBOUTIQUE']) && (int)$_REQUEST['IDBOUTIQUE']>0 ){
        $BoutId=(int)$_REQUEST['IDBOUTIQUE'];
    }
    if(isset($_REQUEST['IdBoutique']) && (int)$_REQUEST['IdBoutique']>0 ){
        $BoutId=(int)$_REQUEST['IdBoutique'];
    }
    if(isset($_REQUEST['idboutique']) && (int)$_REQUEST['idboutique']>0 ){
        $BoutId=(int)$_REQUEST['idboutique'];
    }

    if(isset($BoutId) && $BoutId !== $nabysy->MaBoutique->Id){
        $BoutiqueCible=N::GetBoutique($BoutId);
        if($BoutiqueCible && $BoutiqueCible->Id>0){
            N::getInstance()->SelectBoutique($BoutiqueCible->Id);
        }
    }

    //echo __FILE__." Je lance l'authentification dans auth.php ... </br>" ;exit;
    if(isset($nabysy->User)){
        //var_dump("Utilisateur déjà connecté: ".$nabysy->User->Login);
    }

    if(isset(N::$AUTH_BOUTIQUE_ID)){
        if(N::$AUTH_BOUTIQUE_ID >0 ){
            $BoutiqueAuth = N::GetBoutiqueByID(N::$AUTH_BOUTIQUE_ID);
            if($BoutiqueAuth){
                $nabysy->MaBoutique = $BoutiqueAuth ;
                N::SelectDefautBoutique(N::$AUTH_BOUTIQUE_ID);
                $nabysy->SelectBoutique(N::$AUTH_BOUTIQUE_ID);
            }
        }
    }

    if(!isset($nabysy->MaBoutique)){
        $nabysy->ChargeInfos();
    }
    
    $Auth=new xAuth($nabysy, N::$AUTH_DUREE_SESSION) ;
    $UserToken=null ;
    $Err=new xErreur;
    
    if (isset($_REQUEST['Token'])){
        $Token=$_REQUEST['Token'] ;
        //echo "Token a recherche = ".$Token ; //exit;
        $UserToken=xNAbySyGS::DecodeJWToken($Token) ;
        //var_dump($UserToken)."</br>" ;
        //var_dump(__FILE__." L".__LINE__." Je suis maintenant ici avec UserId = ".$UserToken->user_id);
        if (!isset($UserToken)){            
            $Err->TxErreur="(ERR:SESSION_EXP) Votre session a expirée" ;
            $Err->OK=0;
            $Err->Source="auth.class.php" ;
            $Err->Extra="Reconnectez-vous svp." ;
            http_response_code(401);
            $Err->SendAsJSON();
            exit ;
        }
        if (get_class($UserToken)=='xErreur' || get_class($UserToken)=='NAbySy\xErreur'){
            $Err=$UserToken ;
            http_response_code(401);
            $Err->SendAsJSON();          
            exit ;
        }
        
        if(isset($UserToken->IdBoutique) && $UserToken->IdBoutique >0){
            if($nabysy->MaBoutique->Id !== $UserToken->IdBoutique){
                $BoutEnCour = $nabysy->GetBoutique((int)$UserToken->IdBoutique);
                if($BoutEnCour && $BoutEnCour->Id>0){
                    $nabysy->SelectBoutique($UserToken->IdBoutique);
                    if($nabysy->MaBoutique->Id !== $UserToken->IdBoutique){
                        $nabysy->MaBoutique = $BoutEnCour ;
                    }
                }
            }
        }

        $User=new xUser($nabysy,$UserToken->user_id) ;
        //var_dump(__FILE__." L".__LINE__." Je suis maintenant ici avec User = ".$User->Login) ;

        //print_r($UserToken) ;
        //exit;
        //echo "Reponse=: ".$UserToken->user_login ; // Marche bien et retourne la bonne infos
        if ($User->BLOQUE=='OUI' || ($User->ETAT !=='Actif' && $User->ETAT !=='A') ){
            $Err->TxErreur="Compte utilisateur ".$User->Login." bloqué. vérifiez la validité de votre contrat chez ".$nabysy->MODULE->Nom ;
            $Err->OK=0;
            $Err->Source=$User->DataBase ;
            http_response_code(401);
            $Err->SendAsJSON();
            exit ;
        }
        
		$IdUser=$User->Id;
        $Notif=new xErreur;
        $Notif->TxErreur="Connexion Reussit" ;
        $Notif->Extra=json_encode($User) ;        
        $Notif->OK=1 ;
        $nabysy->User=$User ;
        $ConnectByToken=true ;
        $nabysy->UserConnectedByToken = $ConnectByToken ;
    }

    //s'il ne s'agit pas d'une requette vers l'API des Utilisateurs on cherche les parametres Login et Password
    //echo __FILE__." SubStr: ".strtoupper(substr($_REQUEST['Action'],0,strlen("USERAPI_") )) ;exit;

    if(!isset($_REQUEST['Action']) || (isset($_REQUEST['Action']) && strtoupper(substr($_REQUEST['Action'],0,strlen("USERAPI_") )) !='USERAPI_') ){
        //var_dump("Je ne dois pas aller dans userapi") ;
        if (isset($_REQUEST['Login'])){
            $Login=$_REQUEST['Login'] ;
        }elseif (isset($_REQUEST['LOGIN'])){
            $Login=$_REQUEST['LOGIN'] ;
        }elseif (isset($_REQUEST['User'])){
            $Login=$_REQUEST['User'] ;
        }
        if (isset($_REQUEST['Password'])){
            $Password=$_REQUEST['Password'] ;
        } if (isset($_REQUEST['PASSWORD'])){
            $Password=$_REQUEST['PASSWORD'] ;
        }
        
    }

    //var_dump( __FILE__." On verifie que User est bien ici dans auth.php: ".$nabysy->User->Login." </br>") ;

    //$Auth=new xAuth($nabysy,3600) ; //Version Prod Token valable 1 heure
    if(!isset($Auth)){
        $Auth=new xAuth($nabysy,N::$Main::$AUTH_DUREE_SESSION) ; //Version Dev Token Valable 24 heures
    }
    //$nabysy->SelectDB($nabysy->DataBase);
    if(isset($Login)){
        $Login=trim($Login) ;
        $User=new xUser($nabysy,null,$nabysy::GLOBAL_AUTO_CREATE_DBTABLE,null,$Login) ;
    }elseif($ConnectByToken){
        $User=$nabysy->User ;
    }elseif(!isset($User)){
        //echo "Initi User par défaut !!!";
        //echo __FILE__." je suis ici NAbySyYser: ".$nabysy->User->Login."</br>" ;exit;
        $User=new xUser($nabysy,null,$nabysy::GLOBAL_AUTO_CREATE_DBTABLE) ;
    }
    $Err=new xErreur;
    $Err->Source='auth-'.$User->Id.':'.$Login;
    if ($User->Id>0 && !$ConnectByToken){
        if ($User->BLOQUE=='OUI'  ){
            $Err->TxErreur="Compte bloqué. vérifiez la validité de votre contrat chez ".$nabysy->MODULE->Nom ;
            $Err->OK=0;
            if($User->Main::$SendAuthReponse){
                echo json_encode($Err) ;
                http_response_code(419);
            }
            exit ;
        }
        if(isset($_REQUEST['IsModuleConnexion'])){
            if ((int)$_REQUEST['IsModuleConnexion']>0){
                // Connexion d'un module : le poste client n'est pas enregistré.
                // Le mot de passe reste obligatoire (il n'est plus repris de la base). Les modules devront passer leurs token en mot de passe
                $nabysy->NomPosteClient="";
                $nabysy->IdPosteClient=0;
            }
        }
        $Err->Source='auth.php: CheckPassword';
        if ($User->CheckPassword($Password)){
            $Err->Source='auth.php: GetToken';
            $Token=$User->GetToken();
        }
    }

    $UserToken = $Token;
    if(isset($_REQUEST['fordocumentation']) && (int)$_REQUEST['fordocumentation']>0){
        $Liste = N::getInstance()::$UrlRouter->getRegistredRoute();
        $Rep=new xNotification();
        $Rep->OK=1;
        $Rep->Contenue = $Liste ;
        // Routes par ACTION (balises @action), comme USERAPI_DESCRIBE_URL_API_ROUTE : actions publiques, utilisateur autorisé
        if (N::$UrlRouter::PeutVoirDocumentation()){
            $Rep->Autres = ['ACTIONS' => \NAbySy\xNAbySyActionDoc::Liste(false)];
        }
        echo N::getInstance()::$UrlRouter::generateRoutesDocumentationPage($Rep->ToJSON());
        exit;
    }

    if ($Token){
        $IgnoreBillingCheck=false ;
        if(xNAbySyGS::$TECHNOWEB_ACTIVE && isset(xNAbySyGS::$TechnoWEBClient)){
            //On va ignorer si l'utilisateur est en cour de paiement d'un abonnement TechnoWEB
            if(isset($_REQUEST['Action']) && $_REQUEST['Action'] == 'ETS_PAIE_TECHNOWEB'){
                $IgnoreBillingCheck=true;
            }
            if(isset($_REQUEST['Action']) && $_REQUEST['Action'] == 'PAIEMENT_REUSSIT'){
                $IgnoreBillingCheck=true;
            }
            if(isset($_REQUEST['Action']) && $_REQUEST['Action'] == 'PAIEMENT_ERREUR'){
                $IgnoreBillingCheck=true;
            }
            if(!$IgnoreBillingCheck && !xNAbySyGS::$TechnoWEBMgr::BillingIsOK(xNAbySyGS::$TechnoWEBClient)){
                $Reponse=new xNotification();
                $Reponse->OK=0;
                $Reponse->Extra = $Token ;
                $Reponse->TxErreur = "Abonnement expiré. Renouveller votre abonnement svp" ;
                $Billing = xNAbySyGS::$TechnoWEBMgr::GetClientBillingInfos(xNAbySyGS::$TechnoWEBClient);
                $BillOK = xNAbySyGS::$TechnoWEBMgr::BillingIsOK(xNAbySyGS::$TechnoWEBClient);

                $MtAbon=xNAbySyGS::$TechnoWEBMgr::GetMontantAbonnement(xNAbySyGS::$TechnoWEBClient);
                $Montant = $MtAbon;
                $TotalTVA = xNAbySyGS::$TechnoWEBMgr::GetMontantTVA($MtAbon);
                if($TotalTVA != 0){
                    //On prends en charge la TVA
                    $TauxTVA = xNAbySyGS::$TechnoWEBMgr::GetTauxTVA(xNAbySyGS::$TechnoWEBClient);
                    $Montant += $TotalTVA;
                }else{
                    $TotalTVA=0;
                    $TauxTVA=0;
                }

                $Reponse->Contenue['bill'] = [];
                $Reponse->Contenue['bill']['active'] = $BillOK ? 1 : 0 ;
                $Reponse->Contenue['bill']['infos'] = $Billing->ToObject() ;
                $Reponse->Contenue['bill']['tarifs']['MontantHT'] = $MtAbon ;
                $Reponse->Contenue['bill']['tarifs']['Montant'] = $Montant ;
                $Reponse->Contenue['bill']['tarifs']['TauxTVA'] = $TauxTVA ;
                $Reponse->Contenue['bill']['tarifs']['TotalTVA'] = $TotalTVA ;
                $Reponse->Contenue['bill']['tarifs']['Type'] = "ABONNEMENT";
                $Reponse->Contenue['bill']['tarifs']['Duree'] = xNAbySyGS::$TechnoWEBMgr::GetDureeAbonnement(xNAbySyGS::$TechnoWEBClient);
                //On va ajouter la liste des méthodes de paiement et leurs Handles
                $Reponse->Contenue['bill']['tarifs']['methodepaies']=[];
                if(count(xNAbySyGS::$ListeModulePaiement)){
                    foreach(self::$ListeModulePaiement as $Mod){
                        try{
                            if ($Mod instanceof IModulePaieManager){
                                if ($Mod->HandleModuleName() != ""){
                                    $Meth=[
                                        "Nom" => $Mod->UIName() ,
                                        "Description" => $Mod->Description(),
                                        "HandleName" => $Mod->HandleModuleName(),
                                        "Logo" => $Mod->LogoURL(),
                                    ];
                                   $Reponse->Contenue['bill']['tarifs']['methodepaies'][] = $Meth ;
                                }
                            }
                        }
                        catch (Exception $ex){

                        }
                    }
                }
                $Reponse->SendAsJSON();
            }
        }
        $Auth->EnteteAPI() ;
        $Notif=new xErreur;
        $Notif->OK=1;
        $Notif->Extra=$Token ;
        $vUserStr =  $User->ToJSON(false, xAuth::$ColonneToIgnore);
        $vUser = json_decode($vUserStr);
        $Notif->Autres = $vUser ; //$User->ToObject();

        //On envoie un mail test
        //$mail=new xMailEngine($nabysy,null,true,"mailrpt",null,"xxxx@groupe-pam.net","NAbySyPhp-Api", "xxxxxx", "xxxxxxx.groupe-pam.net");
        //$mail->EnvoieMail(['moneamil@hotmail.com'], "TEST DEPUIS NAbySyPhp Api", "Si vous lisez ce message, la connexion SMTP depuis votre PC fonctionne parfaitement !") ;
        
        $Notif->Source='auth-'.$User->Id.':'.$Login;
        $nabysy->User=$User ;
        $SendToken=true ;
        if(isset($_REQUEST['NO_TOKEN']) && (int)$_REQUEST['NO_TOKEN']>0){
            $SendToken=false;
        }
        if($SendToken && $User->Main::$SendAuthReponse && !$ConnectByToken){
            http_response_code(200);
            echo json_encode($Notif) ;
            exit ;
        }else{
            if(isset($_REQUEST['AUTH']) && ((int)$_REQUEST['AUTH']>0) ){
                http_response_code(200);
                echo json_encode($Notif) ;
                exit ;
            }
        }
        
    }else{
        if(isset($_REQUEST['Action']) && $_REQUEST['Action']=='NABYSY_STRUCURE_UPDATE'){
            N::$NO_AUTH = true;
        }
        if(!N::$NO_AUTH){
            //Authentification a échouée
            //var_dump(__FILE__. " "." L".__LINE__." Token = ". $Token);
            $Auth->EnteteAPI() ;
            $Err->TxErreur="L".__LINE__." Vous etes pas authorisé." ;
            if(xNAbySyGS::$TECHNOWEB_ACTIVE){
                $Err->Autres = "TECHNOWEB_ACTIVE" ;
                if(!isset(xNAbySyGS::$TechnoWEBClient)){
                    $Err->Autres =  "Aucun compte TechnoWEB trouvé" ;
                }
            }
            
            $Err->OK=0;
            //$nabysy->User=null ;
            if($User->Main::$SendAuthReponse){
                http_response_code(401);
                //echo json_encode($Err) ;
            }elseif(isset($_REQUEST['AUTH']) && ((int)$_REQUEST['AUTH']>0) ){
                http_response_code(401);
            // echo json_encode($Err) ;            
            }
            $Err->SendAsJSON();
            exit;
        }
        //Sinon on continue sans authentification
    }


?>