<?php
    /**
     * END-POINT NAbySy GS API
     * By Paul Isidore A. NIAMIE
     */

use NAbySy\xAuth;
use NAbySy\xErreur;
use NAbySy\xNAbySyGS;
use NAbySy\xNotification;
use NAbySy\xUser;
	

if (!class_exists('N')) {
	/**
	 * La Class static N regroupe l'ensemble des fonctions static de l'objet central NAbySyGS.
	 */
	class N extends xNAbySyGS { 
		final public function __get($key) {
			$method = 'get' . ucfirst($key);
			if (method_exists($this, $method)) {
			  return $this->$method($this->data[$key]);
			} else {
			  return parent::getInstance(); // self::$Main;
			}
		}
	}
}
    $IsFirstRequest=N::$IsFirstSetup ;
    

    if(!isset($nabysy)){
        $nabysy = N::getInstance() ;
    }

	$PARAM=$_REQUEST;

    $ChampAction='Action';
	$action=null ;
	if (isset($PARAM[$ChampAction])){
		$action=$PARAM[$ChampAction] ;
	}
    if (isset($PARAM[strtolower($ChampAction)])){
		$action=$PARAM[strtolower($ChampAction)] ;
	}

    if(!isset($action)){
        $postData=N::ConvertBodyPostToArray();
        if($postData){
            $_REQUEST=$postData;
            $_POST=$postData ;
            if (is_array($_REQUEST)){
                $PARAM=$_REQUEST;
                if (isset($PARAM[$ChampAction])){
                    $action=$PARAM[$ChampAction] ;
                }
                if (isset($PARAM[strtolower($ChampAction)])){
                    $action=$PARAM[strtolower($ChampAction)] ;
                }
                //$nabysy->ReadConfig();
            }
        }
        //echo json_encode($_POST);
    }
   	
    $Err=new xErreur ;
    $Err->TxErreur='Erreur';
    $Err->OK=0 ;
    if (!isset($action)){		
        //Il n'y a pas d'action, on retourne a la page précedente
        $Err->OK=0;
        $Err->TxErreur='Action non définit !' ;
        $Err->Source= __FUNCTION__ ;
        $reponse=json_encode($Err) ;
        echo $reponse ;
        exit;	
	}

    $PourAccesRobot=false;
    if (isset($PARAM['CLIENT_GENERAL'])){
        if ((int)$PARAM['CLIENT_GENERAL']>0){
            if (!isset($PARAM['LOGIN']) && !isset($PARAM['Login']) ){
                $fakeUser=new xUser($nabysy,0);
                $fakeUser->Id=-1 ;
                $fakeUser->Login="ACCES_ROBOT";
                $fakeUser->Password='NAbySyGS#ROBOT'.date('Y');
                $fakeUser->NIVEAUACCES=1;
                $fakeUser->Nom ="GENERAL";
                $fakeUser->Prenom="ACCES_ROBOT";

                $Auth=new xAuth($nabysy);
                $Token=$Auth->GetToken($fakeUser);
                $nabysy->UserToken=$Token ;
                $nabysy->User=$fakeUser ;
                $PourAccesRobot =true;

                $PARAM['Login']=$fakeUser->Login ;
                $PARAM['Password']=$fakeUser->Password ;
            }
        }
    }
    
    if($action == 'NABYSY_STRUCURE_UPDATE'){
        $PourAccesRobot=true ;
        N::$ActiveUrlRouter = false; //Désactiver le routeur URL pour les actions de mise à jour de la structure de la base de données.
    }

    if(strtolower($action) == 'auth'){
        N::ReadHttpAuthRequest();
        return;
    }

    if (!$PourAccesRobot){
        if (!$nabysy->ValideUser()){
            exit;
        }
    }

    //On s'assure qu'aucun module de routage est abilité à traiter la requette
    if(N::$ActiveUrlRouter){
        $Rep=N::$UrlRouter::resolveUrlRoute(true);
        if($Rep->OK>0){
            //La requette a été traitée par un Routeur:
            N::$Log->Write("Requette traitée par un Router: ".json_encode($Rep));
            exit;
        }
    }

    /** Traitement des Actions : framework et application hôte, ordre configurable (xNAbySyGS::$HOST_ACTIONS_FIRST) */
        $dossier_action=[] ;
        $SourcesFramework = [
            ['gs',  N::ModuleGSFolder().DIRECTORY_SEPARATOR],
            ['mod', N::CurrentFolder()."moduleExterne/"],
        ];
        $SourcesHote = [
            ['gs',  N::ModuleGSHostFolder(true).DIRECTORY_SEPARATOR],
            ['mod', N::CurrentFolder(true)."moduleExterne/"],
        ];
        $NAbySySourcesActions = N::$HOST_ACTIONS_FIRST
            ? array_merge($SourcesHote, $SourcesFramework)
            : array_merge($SourcesFramework, $SourcesHote);   // défaut : comportement actuel

        foreach ($NAbySySourcesActions as [$NAbySyTypeSource, $NAbySyRepSource]) {
            $NAbySyRepSource = str_replace('\\', DIRECTORY_SEPARATOR, $NAbySyRepSource);
            if (!$nabysy::IsDirectory($NAbySyRepSource)) { continue; }
            foreach ((scandir($NAbySyRepSource) ?: []) as $NAbySyDos) {       // scandir : ordre alphabétique, identique Windows/Linux
                if ($NAbySyDos == "." || $NAbySyDos == ".." || $NAbySyDos == "Thumbs.db") { continue; }
                $NAbySyChemin = $NAbySyRepSource.$NAbySyDos;
                if (!is_dir($NAbySyChemin)) { continue; }
                if ($NAbySyTypeSource === 'gs') {
                    $fichier_action = $NAbySyChemin."/".$NAbySyDos."_action.php";
                    if (file_exists($fichier_action)) {
                        $dossier_action[] = $fichier_action;
                        include_once $fichier_action;
                    }
                    continue;
                }
                // moduleExterne : tous les *_action.php du dossier du module
                foreach ((scandir($NAbySyChemin) ?: []) as $NAbySyFic) {
                    $fichier_action = $NAbySyChemin."/".$NAbySyFic;
                    if (is_dir($fichier_action) || !str_ends_with($NAbySyFic, "_action.php")) { continue; }
                    $dossier_action[] = $fichier_action;
                    include_once $fichier_action;
                }
            }
        }
    /** end region */


    //var_dump($dossier_action);
   $Err->TxErreur='Aucun module ne peut traiter votre demande.';
    if($nabysy->ActiveDebug && N::$LogLevel>=3){
        $Err->Source=__FILE__;
    }
    if(isset($_REQUEST['TRACKERID'])){
        $Err->Source = $_REQUEST['TRACKERID'];
    }
    
    if($action == 'NABYSY_STRUCURE_UPDATE'){
        $PourAccesRobot=true ;
        $Rep=new xNotification();
        $Rep->OK=1 ;
        $Rep->Extra = "NABYSY_STRUCURE_UPDATE";
         $Rep->Contenue="Mise à jour de la structure de la base de données effectuée avec succès.";
        if(N::$IsFirstSetup){
            $Rep->Extra = "NABYSY_STRUCURE_INITIAL_SETUP" ;
             $Rep->Contenue="Configuration initiale. Effectuer un second Appel pour terminer la configuration.";
             xNAbySyGS::TurnOffIsFirstSetup();
        }        
        $Rep->SendAsJSON();
    }

    //Si on arrive ici c' est qu' aucun module n' a pus g'erer la requete
    if (isset($action)){
        $Err->TxErreur .= " ".$action." n'est pas définit." ;
    }
    $Err->SendAsJSON();

?>