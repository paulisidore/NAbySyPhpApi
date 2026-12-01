<?php
/*
 * (c) Paul Isidore A. NIAMIE <paul.isidore@gmail.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

//Déclaration des espace de nom
namespace NAbySy ;

mb_internal_encoding('UTF-8');

include_once 'definition_err.php';
include_once 'definition_nabysytype.php';

include_once 'xModuleInfo.php';
include_once 'format.class.php' ;
include_once 'devises.class.php' ;
include_once 'xNabySyCustomListOf.class.php' ;

include_once 'erreur.php' ;
include_once 'notification.class.php';
include_once 'db.class.php' ;
include_once 'xNAbySyRequestSanitizer.class.php' ; // lecture et protection des saisies HTTP (anti-injection SQL)
include_once 'enginehook.i.php';

require_once 'auth.class.php';
require_once "vendor/autoload.php";


include_once 'mod_ext/nombre_en_lettre.php' ;
include_once 'mod_ext/rb.php' ;

include_once 'autoload.i.php' ;
include_once 'autoload.class.php' ;
include_once 'log.class.php' ;
include_once 'orm.i.php' ;
include_once 'ormhelper.i.php';
include_once 'orm.class.php' ;
include_once 'user.class.php' ;
include_once 'technoweb.i.php';
include_once 'lignearticlebl.i.php' ;

include_once 'photo.class.php';
include_once 'fileuploader.class.php';

include_once 'observgen.i.php' ;
include_once 'observgen.class.php' ;

include_once 'lib/sms/sms.i.php' ;
include_once 'lib/BonAchatManager/BonAchatManager.i.php';
include_once 'moduleexterne.i.class.php' ;
include_once 'lib/xCurlHelper/xCurlHelper.i.php';
include_once 'lib/ModulePaieManager/ModulePaieManager.i.php';

include_once 'GsModuleManager.class.php' ;
include_once 'GSUrlRouterManager.class.php';
include_once 'xNAbySyActionDoc.class.php'; // documentation des actions (balises @action), utilisée par /api/describe
include_once 'xNAbySyApiProxy.class.php';

include_once 'xCacheFileMGR.class.php';
include_once 'xDBStateFullSet.class.php' ; //Gestionnaire de cache de la structure de la base de donnée pour éviter les requettes SHOW TABLES et DESC TABLE à répétition

include_once 'xMediaRessource.class.php'; //Gestionnaire de Média pour NAbySyGSApi

include_once 'startupinfo.php' ;

use DateTime;
use DateTimeZone;
use Exception;
use Firebase\JWT\JWT;
use mysqli;
use NAbySy\Events\Engine\Hook\IEngineHook;
use NAbySy\GS\Boutique\xBoutique;
use NAbySy\Lib\BonAchat\IBonAchatManager;
use NAbySy\Lib\BonAchat\xBonAchatManager;
use NAbySy\Lib\Http\xCurlHelper;
use NAbySy\Lib\ModuleExterne\IModuleExterne;
use NAbySy\TechnoWEB\ITechnoWEB;
use NAbySy\Lib\ModulePaie\IModulePaieManager;
use NAbySy\Lib\ModulePaie\PaiementModuleLoader;
use NAbySy\Lib\Sms\xSMSEngine;
use NAbySy\MethodePaiement\xMethodePaie;
use NAbySy\OBSERVGEN\xObservGen;
use NAbySy\ModuleMCP;
use NAbySy\OBSERVGEN\IOBSERVGEN;
use NAbySy\OBSERVGEN\xEventArg;
use NAbySy\OBSERVGEN\xEventReponse;
use NAbySy\ORM\xORMHelper;
use NAbySy\Router\Url\xGSUrlRouterManager;
use NAbySy\Router\Url\xGSUrlRouterResponse;
use NAbySy\xErreur;
use ReflectionObject;
use Throwable;
use xDBStateFullSet;
use xNAbySyCustomListOf;

Class xNAbySyGS
{
	private static string $dbuser ="" ;
	private static string $dbpass = "";
	private static string $dbserver = "127.0.0.1";

	/**
	 * Indique si c'est la première configuration de NAbySyGS. Utile pour le processus d'installation et de configuration initiale.
	 * @var bool
	 */
	public static bool $IsFirstSetup = false ;

	public ModuleMCP $MODULE ;
	public static mysqli $db_link ;
	public static mysqli $master_db_link ;
	public string $dbase ="" ;
	public string $DataBase="" ;
	public string $MainDataBase="" ;
	public string $db_user ="";
	public string $db_pass="" ;
	public string $db_serveur="" ;
	public int $db_port = 3306 ;
	public $BoutiqueID = 0 ;
	public string $BoutiqueNOM ="" ;

	/**
	 * Retourne la liste des boutiques
	 * @var xBoutique[]
	 */
	public array $Boutiques=[];

	public $Erreur;
	public bool $ISCONNECTED = false ;	
	public $MCP_SEPARATEUR ="" ;
	
	public $ActiveDebug=false ;

	/**
	 * 1 pour les messages d'information, 
	 * 2 pour les messages de warning 
	 * 3 pour les messages d'erreur
	 * @var int
	 */
	public static int $LogLevel = 1 ; //1 pour les messages d'information, 2 pour les messages de warning et 3 pour les messages d'erreur

	public bool $MODE_INVENTAIRE_BOUTIQUE = false ;
	public bool $MODE_INVENTAIRE_DEPOT = false ;
	/* Gestion de redirection selon heure */
	public $HeureOuverture ;
	public $HeureFermeture ;
	public $SiteFermeture;
	public $SiteOuverture;
	/* ----------------------------- */

	//public $BaseSite='../kssv3/app/web/index.php' ;
	public $BaseSite ;
	public $RacineSite ;

	/**
	 * Sous-Repertoire de stockage des Modules NAbySy-GS
	 */
	public static string $GSSubDirectory="" ;

	public $Template ;
	public xUser $User;

	public $MasterDataBase ="" ;

	public $UserToken ="" ;

	public $IsLinuxOS=true ;
	public $OS_NAME='Linux OS';

	public static xLog $Log ;

	public static $ListeModuleAutoLoader=[];

	/**
	 * Liste des modules prenant en charge les eventements systeme
	 * @var IEngineHook[]
	 */
	public static array $ListeModuleWithHook = [];

	public static array $ListeModuleExterne = [] ;

	/**
	 * Liste des Observateur
	 * @var xObservGen[]
	 */
	public static array $ListeModuleObserv=[] ;

	/** Contient la liste des tous les Modules de Réduction notemment le module principal de Bon d'Achat */
	public static array $ListeModuleBonAchat=[];

	//public static xSiege $Siege ;

	public static xSMSEngine $SMSEngine ;

	public static xBonAchatManager $BonAchatManager ;

	public static xCurlHelper $CURL ;

	public const GLOBAL_AUTO_CREATE_DBTABLE=true ; //Mettez True si vous etes en mode de developpement;

	public const TEST_MODE=false;	//False pour le mode production

	//La boutique par défaut ou la boutique en cour d'utilisation
	public ?xBoutique $MaBoutique ;

	/** Identifiant du Poste de Saisie utilisé par l'utilisateur */
	public int $IdPosteClient = 0 ;

	/** Nom du Poste de Saisie utilisé par l'utilisateur */
	public string $NomPosteClient = "POS_PLATEFORME" ;

	/**
	 * Liste des Modules de Paiement Présent
	 * @var IModulePaieManager[]
	 */
	public static $ListeModulePaiement =[] ;

	public static xNAbySyGS $Main ;

	public static xGSModuleManager $GSModManager ;

	public static $RequetteToIgnoreInLOG=[] ;

	/**
	 * Si Vrai toutes les requettes seront loggées
	 * @var bool
	 */
	public static bool $LOG_ALL_SQL_REQUETE = false ;

	/**
	 * Si Vrai Seulement les requettes échouée seront loggées
	 * @var bool
	 */
	public static bool $LOG_FAILED_SQL_REQUETE = false ;

	/**
	 * Si vrai, le module 'authentification de NAbySyGS enverra la reponse d'authentification
	 * @var bool
	 */
	public static bool $SendAuthReponse=false ;

	/**
	 * La durée d'une session utilisateur en seconde. 3 heures Par défaut
	 * 3600 secondes X 3h = 10 800 (3heures)
	 * @var int
	 */
	public static int $AUTH_DUREE_SESSION = 3600 * 3 ;

	/**
	 * Clé de signature des jetons JWT.
	 * Priorité : constante __JWT_KEY__, puis variable d'environnement NABYSY_JWT_KEY, puis "nabysygscloud".
	 * Modifiable avant N::Init() avec xNAbySyGS::SetAuthJWTKey().
	 */
	public static string $AUTH_JWT_KEY = "nabysygscloud" ;

	// --- ordre des actions (utilisé par gs_api.php, proposition 03) ---
	/**
	 * false (défaut, comportement actuel) : actions du framework puis de l'application hôte.
	 * true : actions de l'application hôte d'abord, ce qui permet de redéfinir une action du framework.
	 * Réglage : constante __HOST_ACTIONS_FIRST__ ou variable d'environnement NABYSY_HOST_ACTIONS_FIRST=1.
	 */
	public static bool $HOST_ACTIONS_FIRST = false ;

	/**
	 * Si fournit, la variable sera compléter à la racine du site web qui heberge NAbySY
	 * @var null|string
	 */
	public static ?string $BASEDIR = null ;

	/**
	 * Id de la boutique chargée de l'authentification des Utilisateurs
	 * @var null|int
	 */
	public static ?int $AUTH_BOUTIQUE_ID = null ;

	public bool $DesableTokenCheckingOnLoad = true ;

	public static ?xNAbySyGS $ParentNAbySy = null ;

	public static xGSUrlRouterManager $UrlRouter ;

	/**
	 * Si oui, le Routage par URL sera actif même si on n'appel pas la méthode
	 * N::ReadUrlRouterRequest();
	 * @var bool
	 */
	public static bool $ActiveUrlRouter = true ;

	/**
	 * Par défaut, si aucune route par URL trouvé, Les routes par paramètre (Méthode NAbySy NAtif) seront vérifiées
	 * @var bool
	 */
	public static bool $ByPasseNoUrlRoute = true;

	/** Paramétrage de l'etablissement */
	public ?xORMHelper $Parametre ;

	public static ITechnoWEB |null $TechnoWEBMgr ;

	/**
	 * Dossier de Travail de la base de donnée en cour
	 * @var string
	 */
	public string $RepWork = '' ;

	/**
	 * Liste des Client PAM / Boutiques chargée dans le cache
	 * @var array
	 */
	public static $ListeBoutique=[];

	/**
	 * Si VRAI, Le module d'authentification ignorera l'authentification de l'Utilisateur.
	 * Utile pour l'affichage des données d'une Boutique en Ligne. Activez cette option uniquement 
	 * pour ignorer l'authentification des utilisateurs.
	 * Par défaut tous les utilisateurs doivent s'authentifier pour accéder aux différents API
	 * @var bool
	 */
	public static bool $NO_AUTH = false;

	/**
	 * Gestion des modules de paiements déclaré dans la Base de donnée
	 * @var xMethodePaie
	 */
	public static xMethodePaie $DBModulePaieMgr ;


	/**
	 * Si true, le cache de la base de donnée sera créé au chargement de la classe. Sinon, il sera créé à la première requette SQL.
	 * @var bool
	 */
	public static bool $CREATE_DBCACHE_ON_LOAD = true ;

	public static bool $CanUseDBStateFullSet = false ; //Indique si la classe de cache de la structure de la base de donnée est opérationnelle et peut être utilisée. Si false, les vérifications de l'existence des bases de données, tables et champs se feront en temps réel via des requettes SQL directes.

	private string $dbcache_file = __DIR__.DIRECTORY_SEPARATOR."dbcache_schema.php";

	/**
	 * Retourne le dossier d'installation du Module
	 * @var string
	 */
	public static string $NABYSY_DIRECTORY = __DIR__.DIRECTORY_SEPARATOR ;

	/**
	 * Maintient une liste des dernières erreurs liées aux évènements
	 * @var xEventReponse[]
	 */
	public static array $LastEventError = [];

	/**
	 * Maintient une liste des dernières réponse réussit des évènements
	 * @var xEventReponse[]
	 */
	public static array $LastEventSuccess = [];

	/**
	 * Contient le dernier contenue brute du CORP de la requette reçus.
	 * @var string
	 */
	public static string $LastHttpBodyContent="";

	/**
	 * Dernier Objet JSON passé dans le corps HTTP
	 * @var null|object
	 */
	public static ?object $LastJsonObjectInBody=null;

	/**
	 * Si le module est connecté via le Réseau TechnoWEB retourne VRAI
	 * @var bool
	 */
	public static bool $TECHNOWEB_ACTIVE = false;

	/**
	 * Le nom d'utilisateur par défaut attribué à l'objet User si l'authentification est désactivée.
	 */
	public const NO_AUTH_USER = 'NO_AUTH_USER';

	/**Cette variable est utilisée pour éviter de re-executer les boucles infinies dans le traitement des évènements */
	private static bool $running_event_loop = false ;
	private static ?object $last_event_orm_objet = null ;

	/**Indique si l'utilisateur a utilisé un TOken pour se connecter */
	public bool $UserConnectedByToken = false;

	/**Si Vrai, la création dynamique des champs dans la base de donnée est vérouillée. Activer ce paramètre en Production */
	public static bool $GLOBAL_LOCK_AUTO_CREATE_FIELD = false;

	public static bool $INITIAL_BOOTING = false;

	/**
	 * Informations liées au compte TechnoWeb en cour d'utilisation
	 * @var null|xORMHelper
	 */
	public static ?xORMHelper $TechnoWEBClient = null;

	/**
	 * Liste des entête à ajouter aux authorisations CORS
	 */
	public static array $CORS_ALLOW_HEADER = [];

	public function __construct($Myserveur,$Myuser,$Mypasswd,ModuleMCP $mod,$db,$MasterDB="nabysygs", int $port=3306, 
		string $baseDir=null, ?bool $desableTokenAuth=true){ 
		self::$Main = $this ;
		if(isset($baseDir)){
			if( $baseDir !==''){
				self::$BASEDIR = $baseDir ;
			}
		}
		if (!isset(self::$Log)){
			$Dt=date('mY') ;
			self::$Log=new xLog($this,"NAbySyGS_Log-".$Dt.".csv") ;
			//self::$Log->Write("Chargement du Module Principal NAbySy RH-RS");
		}
		if(isset($desableTokenAuth)){
			$this->DesableTokenCheckingOnLoad = $desableTokenAuth ;
		}

		self::$dbuser = $Myuser ;
		self::$dbpass = $Mypasswd ;
		self::$dbserver = $Myserveur ;

		if (php_sapi_name() !== 'cli'){
			if(isset($_SERVER['REQUEST_URI'])){
				$Chemin=explode("/",$_SERVER['REQUEST_URI']) ;
				$this->RacineSite=$Chemin[1] ;
				$this->BaseSite='/'.$Chemin[1].'/app/web/index.php' ;
			}
		}

		$this->MCP_SEPARATEUR="*--*" ;
		$this->MODULE = $mod;
		$this->MODULE->Version =self::VERSION() ;
		$this->dbase = $db ;
		$this->DataBase=$db ;
		$this->MainDataBase=$MasterDB ;
		$this->MasterDataBase=$this->MainDataBase ;
		$this->MODE_INVENTAIRE_BOUTIQUE=false ;
		$this->MODE_INVENTAIRE_DEPOT=false ;

		self::$RequetteToIgnoreInLOG = [];
		self::$RequetteToIgnoreInLOG[]='SELECT';
		self::$RequetteToIgnoreInLOG[]='ALTER TABLE';
		
				
		$this->OS_NAME=PHP_OS;
		if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
			$this->IsLinuxOS=false;
		} else {
			$this->IsLinuxOS=true;
		}
		/* Correction du Fuseau Horraire */
		//echo date_default_timezone_get();
		date_default_timezone_set("Africa/Dakar");

		$phpVersion=explode('.',phpversion());
		if (count($phpVersion)){
			if ((int)$phpVersion[0]<8){
				$Err=new xErreur;
				$Err->OK=0;
				$Err->TxErreur = "La version PHP ".phpversion()." n'est pas prise en charge. Migrer vers la version 8.2.0 au minimum.";
				echo json_encode($Err);
				exit;
			}
			if ((int)$phpVersion[1]<2){
				$Err=new xErreur;
				$Err->OK=0;
				$Err->TxErreur = "La version PHP ".phpversion()." n'est pas prise en charge. Migrer vers la version 8.2.0 au minimum.";
				echo json_encode($Err);
				exit;
			}
		}

		self::verifierGroupeApache(); //Vérifie uniquement en mode CLI que l'utilisateur à bien les droits apaches

		$userGSFolder = self::ModuleGSHostFolder() ; //Provoque la vérification de l'installation Initiale de NAbySyGS et la création du dossier de stockage des Modules GS

		if(!isset(self::$master_db_link)){
			if(self::$IsFirstSetup){
				self::$Log->AddToLog("Création éventuelle de la base de donnée Master...");
				try {
					//On vérifie la présence de la base de donnée Master
					self::$master_db_link = new mysqli($Myserveur, $Myuser, $Mypasswd, null,$port) or die("Master DB Connection Error ".mysqli_error(self::$master_db_link ));
					if(!self::createMasterDB($this->MODULE)){
						$Err=new xErreur;
						$Err->OK=0;
						$Err->TxErreur = "Création impossible de la Base de donnée master ".$this->MasterDataBase.".";
						$Err->SendAsJSON();
					}
					self::$Log->AddToLog("Base de donnée Master OK");
				} catch (\Throwable $th) {
					//throw $th;
					$Err=new xErreur;
					$Err->OK=0;
					$Err->TxErreur = "Base de donnée master ".$this->MasterDataBase." impossible à créer: ".$th->getMessage()." dans ".$th->getFile()." ligne ".$th->getLine();
					$tr=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 7);
					$oTr=$tr[1];
					$Err->Source = $tr;
					$Err->SendAsJSON();
				}
			}

			try {
				self::$master_db_link = new mysqli($Myserveur, $Myuser, $Mypasswd, $MasterDB,$port) or die("Master DB Connection Error ".mysqli_error(self::$master_db_link ));
			} catch (\Throwable $th) {
				$Err=new xErreur;
				$Err->OK=0;
				$Err->TxErreur = "Erreur de connexion à la base de donnée Master : " . $th->getMessage();
				$this->Erreur=$Err->TxErreur ;
				$this->ISCONNECTED=false ;
				$Err->SendAsJSON();
				return;
			}
		}

		if(!isset(self::$db_link) || ($Myserveur !== $this->db_serveur && $this->db_serveur !=="") ){
			if($port <= 0){
				$port=3306;
			}
			$UserMasterDB=false;
			if(isset(self::$master_db_link)){
				$UserMasterDB=true ;
			}			
			if(!self::instanceDBExist($Myserveur, $Myuser, $Mypasswd, $port, $mod, $UserMasterDB)){
				try {
					if(!isset( self::$db_link )){
						self::$db_link = new mysqli($Myserveur, $Myuser, $Mypasswd,null ,$port) or die("Error ".mysqli_error(self::$db_link ));
					}
					if(isset( self::$db_link )){
						//Fermeture de la connexion précédente
						self::$db_link->close()  ;
					}
				} catch (\Throwable $th) {
					$Err=new xErreur;
					$Err->OK=0;
					$Err->TxErreur = "Erreur de connexion à la base de donnée : " . $th->getMessage();
					$this->Erreur=$Err->TxErreur ;
					$this->ISCONNECTED=false ;
					$Err->SendAsJSON(true);
					return;
				}
			}
			
			self::$db_link = new mysqli($Myserveur, $Myuser, $Mypasswd, $db,$port) or die("Error ".mysqli_error(self::$db_link )); // mysql_connect($serveur,$user,$passwd);                        // connection serveur
			
			if (!self::$db_link){
				$Err=new xErreur;
				$Err->OK=0;
				$Err->TxErreur = "Erreur de connexion à la base de donnée : " . mysqli_error(self::$db_link);
				$this->Erreur=$Err->TxErreur ;
				$this->ISCONNECTED=false ;
				$Err->SendAsJSON(true);				
				return;
			}
			$this->db_port=$port ;
			$this->Erreur="" ;
			$this->ISCONNECTED=true ;
			$this->db_user=$Myuser ;
			$this->db_pass=$Mypasswd ;
			$this->db_serveur=$Myserveur ;
			$this->UserToken=null ;


			if ($this->IsLinuxOS){
				try{
					//self::$db_link->query("SET time_zone = 'Africa/Dakar'");
				}catch(Exception $ex){
					// A cause des serveur MySQL de ONET SOLUTIOn qui utilise que MySQL d'Oracle
					self::$Log->Write($ex->getMessage());
				}				
			}
			
			$MAJ=$this->MAJ_DB() ;
			
			self::$CURL=new xCurlHelper($this);

			/* Chargement des Modules avec Autoload 				
				Autoload des interfaces/class du dossier rh
					Autoload des interfaces (sous dossier rh)
				Autoload des interfaces/class du dossier rs
					Autoload des interfaces (sous dossier rs)
			*/
			if(!is_dir(self::CurrentFolder()."gs" )){
				try {
					mkdir(self::CurrentFolder()."gs", 0777, true);
				} catch (\Throwable $th) {
					//throw $th;
					if(!is_dir(self::CurrentFolder()."gs" )){
						self::$Log->Write("Impossible de créer le dossier gs dans ".self::CurrentFolder()."gs");
						$Err=new xErreur();
						$Err->OK=0;
						$Err->TxErreur="Impossible de créer le dossier gs dans ".self::CurrentFolder()."gs";
						echo json_encode($Err);
						exit;
					}
				}
			}
			self::$CREATE_DBCACHE_ON_LOAD = false ;

			if(!file_exists($this->dbcache_file)){
				self::$CREATE_DBCACHE_ON_LOAD = true ;
			}
			self::$LOG_FAILED_SQL_REQUETE = false ;
			self::$LOG_ALL_SQL_REQUETE = false ;
			xDBStateFullSet::init($this, $this->dbcache_file, self::$LOG_ALL_SQL_REQUETE, self::$LOG_FAILED_SQL_REQUETE);
			self::$CanUseDBStateFullSet = xDBStateFullSet::Ready();

			if (!isset(self::$DBModulePaieMgr)){
				self::$INITIAL_BOOTING = true;
				//var_dump("Chargement des Modules de Gestion GS...");
				self::LoadModuleGS();

				//var_dump("Chargement du Module de Gestion des Modules de Paiement");
				self::LoadModuleLib(self::$LogLevel);

				//var_dump("Chargement des infos client...");
				$this->ChargeInfos() ;

				//var_dump("Chargement des Modules Externes...");
				self::LoadExternalModuleLib();

				//var_dump("Chargement du Module de Paiement...");
				self::$DBModulePaieMgr=new xMethodePaie($this);

				//var_dump("Chargement du Loader de Modules de Paiement...");
				$PMLoader=new PaiementModuleLoader($this); // PaiementModuleLoader($this); //Chargement automatique des Modules de paiements disponible
			}

			/* Modification du jeu de résultats en utf8mb4 */
			self::$db_link->set_charset("utf8mb4");
			//printf("Jeu de caractère en cour : %s\n", self::$db_link->character_set_name());

			//$this->AddToJournal("SYSTEME",0,"DEBUG","Prêt pour les opérations !") ;
			
			
			
			if(isset($this->MaBoutique)){
				if($this->MaBoutique->DataBase !== $this->DataBase){
					$Lst=$this->MaBoutique->ChargeListe("dbname like '".$this->DataBase."'") ;
					if($Lst->num_rows>0){
						$rw=$Lst->fetch_array() ;
						$IdB=0;
						if(isset($rw['id'])){
							$IdB=$rw['id'] ;
						}elseif(isset($rw['ID'])){
							$IdB=$rw['ID'] ;
						}elseif(isset($rw['Id'])){
							$IdB=$rw['Id'] ;
						}
						$Bout=new xBoutique($this,$IdB) ;
						$this->MaBoutique=$Bout ;
					}
				}
				$this->MAJ_DB() ;
			}			
			
			if(!self::$TECHNOWEB_ACTIVE){
				self::$SMSEngine=new xSMSEngine($this);
			}
			
			//self::$BonAchatManager=new xBonAchatManager($this);			
			$NbObserverChargePrec = count(self::$ListeModuleObserv);
			foreach (self::$ListeModuleAutoLoader as $AutoLoad){
				//On chargera uniquement les Observateurs				
				foreach ($AutoLoad->ListeModule as $Mod){
					//Un Observer à après x et son nom, le mot 'Observ'
					//var_dump($Mod);
					if (preg_match('/^x.+Observ$/', $Mod[0])){
						//On charge le Module Observeur
						$fichier_observ =$Mod[1].DIRECTORY_SEPARATOR.$Mod[0].'.class.php';
						
						if(file_exists($fichier_observ)){
							try {
								$NameSp= self::getNamespaceFromFile($fichier_observ);
								if(!isset($NameSp)){
									$NameSp ="";
								}
								include_once $fichier_observ ;
								$ClassN=$NameSp.'\\'.$Mod[0] ;
								$NewObserv=new $ClassN($this);

							} catch (\Throwable $th) {
								if($this->ActiveDebug){
									if(self::$LogLevel>2){
										throw $th;
									}
								}
							}
							
						}
						
					}
				}
			}

			self::$Main = $this ;

			if(!self::$TECHNOWEB_ACTIVE || !isset(self::$GSModManager )){
				self::$GSModManager = new xGSModuleManager(self::$Main);
			}

			$this->ReadConfig() ;

			
			if(!self::$TECHNOWEB_ACTIVE || !isset(self::$UrlRouter )){
				self::$UrlRouter = new xGSUrlRouterManager($this);
			}
			//Lecture eventuelle du Token passé dans le Header
			xAuth::extractFromHeader();
			self::$INITIAL_BOOTING = false;
		}

	}

	public static function initializeTechnoWEB(ITechnoWEB $manager): void {
        self::$TechnoWEBMgr = $manager;
		if(isset(self::$TechnoWEBMgr)){
			if(isset($_REQUEST['IDTECHNOWEB'])){
				$nabysy = self::getInstance(null,true);
				$nabysy->LoadDataBaseFromTechnoWEBClient(true);
				//self::$Log->Write("TechnoWeb: BD avant LoadModuleLib: ".$nabysy->MaBoutique->DBName,1) ;
				//$nabysy::LoadModuleLib(2);
				//self::$Log->Write("TechnoWeb: BD Après LoadModuleLib: ".$nabysy->MaBoutique->DBName,1) ;
				$nabysy::LoadModuleGS();
				self::$Main = $nabysy ;
				//self::$Log->Write("BOUTIQUE NNN: ".$nabysy->MaBoutique->Nom);
				//self::$Log->Write("BOUTIQUE III: ".$nabysy->MaBoutique->DBName);
				//self::$Log->Write("TechnoWeb: Resolution terminé Base de donnée du Client: ".$nabysy->MaBoutique->DBName, 1) ;
			}
		}
    }

	/**
	 * Permert de se connecter ou reconnecter à un autre serveur MariaDB
	 * @param string $Myserveur 
	 * @param string $Myuser 
	 * @param string $Mypasswd 
	 * @param ModuleMCP $mod 
	 * @param string $db 
	 * @param int $port 
	 * @return void 
	 * @throws Throwable 
	 */
	public function restartConnexion(string $Myserveur,string $Myuser,string $Mypasswd, ModuleMCP $mod, string $db, int $port=3306, bool $IsForTechnoWEB=false){ 
		if (!isset(self::$Log)){
			$Dt=date('mY') ;
			self::$Log=new xLog($this,"NAbySyGS_Log-".$Dt.".csv") ;
			//self::$Log->Write("Chargement du Module Principal NAbySy RH-RS");
		}

		self::$dbuser = $Myuser ;
		self::$dbpass = $Mypasswd ;
		self::$dbserver = $Myserveur ;

		$this->dbase = $db ;
		$this->DataBase=$db ;
		
		$this->MODE_INVENTAIRE_BOUTIQUE=false ;
		$this->MODE_INVENTAIRE_DEPOT=false ;		

		$userGSFolder = self::ModuleGSHostFolder() ; //Provoque la vérification de l'installation Initiale de NAbySyGS et la création du dossier de stockage des Modules GS
		
		$CanReconnect = true ;
		if(isset(self::$db_link) && $Myserveur !== $this->db_serveur){
			//var_dump($Myserveur);
			//var_dump($this->db_serveur);exit;
			if(!self::IsDBlinkClosed(self::$db_link)){
				try {
					self::$db_link->close()  ;
				} catch (\Throwable $th) {
					//throw $th;
				}
			}
		}

		if(!isset(self::$db_link) || $CanReconnect){
			if($port <= 0){
				$port=3306;
			}
			try{
				$this->ISCONNECTED=false ;
				self::$db_link = new mysqli($Myserveur, $Myuser, $Mypasswd, $db,$port) or die("Error ".mysqli_error(self::$db_link )); // mysql_connect($serveur,$user,$passwd);                        // connection serveur
				$this->db_serveur = $Myserveur;
			}catch(\Throwable $th){
				$Err=new xErreur;
				$Err->OK=0;
				if(self::$LogLevel>2 && $this->ActiveDebug){
					$Err->Autres="Serveur : ".$Myserveur." | User = ".$Myuser." | Port = ".$port ;
				}
				$Err->TxErreur = "Erreur de connexion à la base de donnée : " . $th->getMessage();
				$this->Erreur=$Err->TxErreur ;
				$this->ISCONNECTED=false ;
				$Err->SendAsJSON(true);
				return;
			}
			
			if (!self::$db_link){
				$Err=new xErreur;
				$Err->OK=0;
				$Err->TxErreur = "Erreur de connexion à la base de donnée : " . mysqli_error(self::$db_link);
				$this->Erreur=$Err->TxErreur ;
				$this->ISCONNECTED=false ;
				$Err->SendAsJSON(true);				
				return;
			}
			$this->db_port=$port ;

			$this->Erreur="" ;
			$this->ISCONNECTED=true ;
			$this->db_user=$Myuser ;
			$this->db_pass=$Mypasswd ;
			$this->db_serveur=$Myserveur ;
			$this->UserToken=null ;
			
			if (!isset(self::$DBModulePaieMgr) || $CanReconnect){
				self::LoadModuleGS();
				self::$DBModulePaieMgr=new xMethodePaie($this);
				self::LoadModuleLib(0);
				$this->ChargeInfos() ;
				self::LoadExternalModuleLib();
				$PMLoader=new PaiementModuleLoader($this); // PaiementModuleLoader($this); //Chargement automatique des Modules de paiements disponible
			}

			/* Modification du jeu de résultats en utf8mb4 */
			self::$db_link->set_charset("utf8mb4");
			
			
			if(isset($this->MaBoutique)){
				if($this->MaBoutique->DataBase !== $this->DataBase){
					//$this->MaBoutique->DBName = $db ;
					$this->MaBoutique->DataBase = $db;
					//echo __FILE__." L".__LINE__." MaBoutique Database = ". $this->MaBoutique->DataBase ."</br>";
					$this->MaBoutique->AutoCreate=false ; //Pour ne pas creer dans les BOutique Dynamique
				}
			}
			
			//self::$BonAchatManager=new xBonAchatManager($this);			
			$NbObserverChargePrec = count(self::$ListeModuleObserv);
			foreach (self::$ListeModuleAutoLoader as $AutoLoad){
				//On chargera uniquement les Observateurs				
				foreach ($AutoLoad->ListeModule as $Mod){
					//Un Observer à après x et son nom, le mot 'Observ'
					//var_dump($Mod);
					if (preg_match('/^x.+Observ$/', $Mod[0])){
						//On charge le Module Observeur
						$fichier_observ =$Mod[1].DIRECTORY_SEPARATOR.$Mod[0].'.class.php';
						
						if(file_exists($fichier_observ)){
							try {
								$NameSp= self::getNamespaceFromFile($fichier_observ);
								if(!isset($NameSp)){
									$NameSp ="";
								}
								include_once $fichier_observ ;
								$ClassN=$NameSp.'\\'.$Mod[0] ;
								$NewObserv=new $ClassN($this);

							} catch (\Throwable $th) {
								if($this->ActiveDebug){
									if(self::$LogLevel>2){
										throw $th;
									}
								}
							}
							
						}
						
					}
				}
			}
			if($IsForTechnoWEB){
				self::$TECHNOWEB_ACTIVE = true;
			}
			$this->ReadConfig() ;
			self::$Main = $this ;
		}

	}

	/**
	 * Vérifie si la Base de donnée master existe
	 */
	public static function masterDBExist(): bool {
		$DBExist=false ;
		$TxSQL="SHOW DATABASES LIKE '".self::getInstance()->MasterDataBase."'";
		$Res=self::getInstance()->ReadWrite($TxSQL,false,null,false,true);
		if ($Res->num_rows>0){
			$DBExist=true ;
		}
		return $DBExist ;
	}

	/**
	 * Vérifie si la base de donnée de l'instance en cour existe
	 * @return bool 
	 */
	public static function instanceDBExist(string $serveur, string $user ,string $passwd, int $port, ModuleMCP $mod, ?bool $UseMasterLink=false): bool {
		$DBExist=false ;
		$TxSQL="SHOW DATABASES LIKE '".self::getInstance()->DataBase."'";
		if($UseMasterLink){
			//$TxSQL="SHOW DATABASES LIKE '".self::getInstance()->MasterDataBase."'";
		}
		
		$IsFormasterLink=false;
		if(isset($UseMasterLink) && $UseMasterLink === true){
			$IsFormasterLink=true ;
		}
		$Res=self::getInstance()->ReadWrite($TxSQL,false,null,true,$IsFormasterLink);
		if ($Res->num_rows>0){
			$DBExist=true ;
		}
		return $DBExist ;
	}

	/**
	 * Permet de créer la base de donnée master si elle n'existe pas
	 * @return bool
	 */
	public static function createMasterDB(ModuleMCP $mod): bool {
		$Created=false ;
		$CanCreateTable=false;
		$Rep=new xNotification();
		$Rep->OK=0;
		$Tx=[];

		if (!self::masterDBExist()){
			$Tx[] = "Création de la Base de donnée Master: \n ".self::getInstance()->MasterDataBase."\n ";
			$TxSQL="CREATE DATABASE `".self::getInstance()->MasterDataBase."` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci";
			$Res=self::getInstance()->ReadWrite($TxSQL,true,null,true,true);
			if ($Res){
				$Created=true ;
				$CanCreateTable=true;
			}
		}else{
			$Created=true ;
		}

		if ($CanCreateTable){
			//On crée les tables de la base de donnée master
			$Tx[] = "Création des tables : \n ";
			$Tx[] = "Table journal ...";
			//Table journal
			$TxSQL="CREATE TABLE IF NOT EXISTS `".self::getInstance()->MasterDataBase."`.`journal` (
				`ID` int(11) NOT NULL AUTO_INCREMENT,
				`DATEENREG` date NOT NULL DEFAULT '2000-01-01',
				`HEUREENREG` varchar(10) NOT NULL DEFAULT '',
				`POSTE` varchar(255) NOT NULL DEFAULT '',
				`IDUTILISATEUR` varchar(50) NOT NULL DEFAULT '',
				`NOTE` text NOT NULL,
				`OPERATION` varchar(255) NOT NULL DEFAULT '',
				`DIFFSTOCK` double NOT NULL DEFAULT 0,
				`VALEURDIFFSTOCKPC` double NOT NULL DEFAULT 0,
				`VALEURDIFFSTOCKPV` double NOT NULL DEFAULT 0,
				`IDPRODUIT` double NOT NULL DEFAULT 0,
				`DIFFSTOCKDET` double NOT NULL DEFAULT 0,
				`VALEURDIFFSTOCKDETPC` double NOT NULL DEFAULT 0,
				`VALEURDIFFSTOCKDETPV` double DEFAULT NULL,
				`IP` varchar(30) NOT NULL DEFAULT ' ',
				`PortClient` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`ID`),
				KEY `IndexAcceleration` (`DATEENREG`,`IDUTILISATEUR`)
			  ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
			self::getInstance()->ReadWrite($TxSQL, true,null,true,true);
			$Tx[] = "OK\n";

			$Tx[] = "Table boutique ...";
			//Table boutique
			$TxSQL="CREATE TABLE IF NOT EXISTS `".self::getInstance()->MasterDataBase."`.`boutique` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`IdCompteClient` int(11) NOT NULL DEFAULT 0,
				`Nom` varchar(255) NOT NULL DEFAULT '',
				`Serveur` varchar(255) NOT NULL DEFAULT '127.0.0.1',
				`DBName` varchar(255) NOT NULL DEFAULT 'nabysygs',
				`PdtTable` varchar(255) NOT NULL DEFAULT 'pdtdepot1',
				`TablePrefix` varchar(255) NOT NULL DEFAULT '',
				`DBUser` varchar(255) NOT NULL DEFAULT 'pharmcp',
				`DBPassword` varchar(255) NOT NULL DEFAULT '',
				`ConnexionString` varchar(255) NOT NULL DEFAULT '',
				`ACTIF` int(11) NOT NULL DEFAULT 0,
				`Solde` double NOT NULL DEFAULT 0,
				`IMP_LIGNE` text NOT NULL DEFAULT '',
				`IMP_POLICE` text NOT NULL DEFAULT '',
				`Visible` int(1) NOT NULL DEFAULT 1,
				`URLCALL` varchar(255) NOT NULL DEFAULT '',
				`AutoCalculPV` int(11) NOT NULL DEFAULT 0,
				`TauxPrixVente` int(11) NOT NULL DEFAULT 15,
				`CaissierCanEditFacture` int(11) NOT NULL DEFAULT 0,
				`AdminCanEditFacture` int(11) NOT NULL DEFAULT 1,
				`TicketTxPiedPage` text NOT NULL DEFAULT 'NB: Nous n`acceptons pas les retours ou les Ã©changes de produit. VÃ©rifier les articles avant de partir svp.',
				`UtilisateurInterdit` text NOT NULL DEFAULT '[]',
				`IsBoutique` int(11) NOT NULL DEFAULT 1,
				`DBase` varchar(255) NOT NULL DEFAULT '',
				`MasterDataBase` varchar(255) NOT NULL DEFAULT '',
				`ListePanier` varchar(255) NOT NULL DEFAULT '',
				`IMP_LGNE` varchar(255) NOT NULL DEFAULT '',
				`LOGO_TICKET` varchar(255) NOT NULL DEFAULT '',
				`MODEINVENTAIRE` int(11) NOT NULL DEFAULT 0,
				`MODEINVENTAIREPWD` varchar(255) NOT NULL DEFAULT '',
				`IsDepot` int(11) NOT NULL DEFAULT '0',
				PRIMARY KEY (`id`)
			  ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
			self::getInstance()->ReadWrite($TxSQL, true,null,true,true);
			$Tx[] = "OK\n";

			$Tx[] = "Table parametre ...";
			//Table paramètre
			$TxSQL="CREATE TABLE IF NOT EXISTS `".self::getInstance()->MasterDataBase."`.`parametre` (
				`ID` int(11) NOT NULL AUTO_INCREMENT,
				`IMP_A4` varchar(255) NOT NULL DEFAULT '',
				`IMP_TICKET` varchar(255) NOT NULL DEFAULT '',
				`MONNAIES` varchar(10) NOT NULL DEFAULT '',
				`MONNAIES2` varchar(255) NOT NULL DEFAULT '',
				`ACTIVER_IMPTICKET` int(11) NOT NULL DEFAULT 0,
				`ACTIVER_IMPA4` int(11) NOT NULL DEFAULT 0,
				`LOGO_A4` varchar(255) NOT NULL DEFAULT '',
				`LOGO_TICKET` varchar(255) NOT NULL DEFAULT '',
				`PIED_A4` text NOT NULL,
				`PIED_TICKET` text NOT NULL,
				`PortImprimante` text NOT NULL,
				`NOMMAQUIS` text NOT NULL,
				`EnableOpenCaisse` char(3) NOT NULL DEFAULT 'OUI',
				`VersionTechnoPharm` varchar(255) NOT NULL DEFAULT '',
				`PharmaML_Debug` int(11) NOT NULL DEFAULT 0,
				`CouleurFond` double NOT NULL DEFAULT 32768,
				`CouleurTexte` double NOT NULL DEFAULT 16777215,
				`DontChangeColor` int(11) NOT NULL DEFAULT 1,
				`TechnoWEB_AdresseServeur` varchar(255) NOT NULL DEFAULT '',
				`InfoVersion` text NOT NULL,
				`FACT_SHOW_NEGATIVE_QTE` double NOT NULL DEFAULT 1,
				`Pays` varchar(255) NOT NULL DEFAULT 'SENEGAL',
				`IndicatifAppel` varchar(255) NOT NULL DEFAULT '221',
				`IsForGrossistePharmacie` int(11) NOT NULL DEFAULT 0,
				`MODEINVENTAIRE` double NOT NULL DEFAULT 0,
				`MODEINVENTAIREPWD` varchar(255) NOT NULL DEFAULT '',
				`IMPRESSION_CODEPDTDEFAUT` varchar(255) NOT NULL DEFAULT 'CODEBAR;CODEBAR2',
				`Garde_Activee` double NOT NULL DEFAULT 0,
				`GARDE_HEURE_OUVERTUREOFFICINE` varchar(10) NOT NULL DEFAULT '08:00:00',
				`GARDE_HEURE_FERMETUREOFFICINE` varchar(10) NOT NULL DEFAULT '23:00:00',
				`GARDE_ADRESSE_OFFICINE` varchar(255) NOT NULL DEFAULT '-DAKR',
				`GARDE_TEL_OFFICINE` varchar(255) NOT NULL DEFAULT '',
				`GARDE_REGION` varchar(255) NOT NULL DEFAULT '',
				`GARDE_PAYS` varchar(255) NOT NULL DEFAULT 'Sénégal',
				`GARDE_QUARTIER` varchar(255) NOT NULL DEFAULT '',
				`GARDE_DATE_ACTIVATION` datetime NOT NULL DEFAULT '2010-01-01 00:00:00',
				`GARDE_DUREE` int(11) NOT NULL DEFAULT 7,
				`GARDE_NOTIFIEE` int(11) NOT NULL DEFAULT 0,
				`GARDE_NOTIFIER_LOCALEMENT` int(11) NOT NULL DEFAULT 0,
				`GARDE_DATE_NOTIFIEE` datetime NOT NULL DEFAULT '2010-01-01 00:00:00',
				`GARDE_DATE_NOTIFIER_LOCALEMENT` datetime NOT NULL DEFAULT '2010-01-01 00:00:00',
				`GARDE_IDTECHNOWEB` int(11) NOT NULL DEFAULT 0,
				`GARDE_VILLE` varchar(255) NOT NULL DEFAULT '',
				`GARDE_DUREERESTANT` int(11) NOT NULL DEFAULT 0,
				`GARDE_IDCLIENT` int(11) NOT NULL DEFAULT 0,
				`CouleurLibelleDetail` double NOT NULL DEFAULT 49344,
				`PDTINACTIF_USEDATELIVRAISON` double NOT NULL DEFAULT 1,
				`DB_VERSION` varchar(255) NOT NULL DEFAULT '',
				`DB_UPDATE` double NOT NULL DEFAULT 0,
				`DB_UPDATE_DATE` varchar(255) NOT NULL DEFAULT '23/01/2019:15:44:26',
				`Active_Multi_Peremption` int(11) NOT NULL DEFAULT 1,
				`Active_Remise_Multiple` int(11) NOT NULL DEFAULT 1,
				`PERIODE_ACT_CAISSE` int(11) NOT NULL DEFAULT 0,
				`HeureOuverture` varchar(8) NOT NULL DEFAULT '07:00:00',
				`HeureFermeture` varchar(8) NOT NULL DEFAULT '18:00:00',
				`SiteOuverture` varchar(255) DEFAULT 'kssv3',
				`SiteFermeture` varchar(255) NOT NULL DEFAULT 'kssvx',
				PRIMARY KEY (`ID`)
			  ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
			self::getInstance()->ReadWrite($TxSQL, true,null,true,true);
			$Tx[] = "OK\n";

			$Tx[] = "Table utilisateur ...";
			//Table utilisateur
			$TxSQL="CREATE TABLE IF NOT EXISTS `".self::getInstance()->MasterDataBase."`.`utilisateur` (
				`ID` int(11) NOT NULL AUTO_INCREMENT,
				`NOM` varchar(100) NOT NULL DEFAULT '',
				`PRENOM` varchar(100) NOT NULL DEFAULT '',
				`ADRESSE` text NOT NULL DEFAULT '',
				`TEL` varchar(100) NOT NULL DEFAULT '',
				`LOGIN` varchar(100) NOT NULL DEFAULT '',
				`PASSWORD` varchar(100) NOT NULL DEFAULT '',
				`DATEENTREE` varchar(10) NOT NULL DEFAULT '',
				`DATECREATION` varchar(10) NOT NULL DEFAULT '',
				`HEURECREATION` varchar(10) NOT NULL DEFAULT '',
				`NIVEAUACCES` int(11) NOT NULL DEFAULT 1,
				`PROFILE` varchar(200) NOT NULL DEFAULT '',
				`BLOQUE` char(3) NOT NULL DEFAULT 'NON',
				`CHANGEDATE` int(11) NOT NULL DEFAULT 0,
				`CHANGEFACTURE` int(11) NOT NULL DEFAULT 0,
				`CHANGETOTALBON` int(11) NOT NULL DEFAULT 0,
				`SHOWINVENTAITE_AV` int(11) NOT NULL DEFAULT 0,
				`SHOWFACTURE` int(11) NOT NULL DEFAULT 0,
				`UPDATEPASSWORD` int(11) NOT NULL DEFAULT 0,
				`UPDATESTOCK` int(11) NOT NULL DEFAULT 0,
				`CHANGELIVRAISONDATE` int(11) NOT NULL DEFAULT 0,
				`ETAT` varchar(100) NOT NULL DEFAULT 'Actif',
				`LocalLoginCode` double NOT NULL DEFAULT 0,
				`SHOWCAISSE` double NOT NULL DEFAULT 0,
				`SHOWMAGAZIN` double NOT NULL DEFAULT 0,
				`OnlyLimiteFactToDay` int(11) NOT NULL DEFAULT 0,
				`ShowStockVente` int(11) NOT NULL DEFAULT 0,
				`SHOWMagasin` double NOT NULL DEFAULT 0,
				`ShowFS` double NOT NULL DEFAULT 0,
				`CAN_RETOUR_VENTE` double NOT NULL DEFAULT 1,
				`CAN_RETOUR_BL` double NOT NULL DEFAULT 1,
				`CAN_RETOUR_TRANSACTION` double NOT NULL DEFAULT 1,
				`CAN_CANCEL_VENTE` double NOT NULL DEFAULT 1,
				`CAN_CANCEL_BL` double NOT NULL DEFAULT 1,
				`CAN_CANCEL_TRANSACTION` double NOT NULL DEFAULT 1,
				`Signature` text NOT NULL DEFAULT '',
				`IdEmploye` int(11) NOT NULL DEFAULT 0,
				`CompteEmploye` varchar(255) NOT NULL DEFAULT '',
				PRIMARY KEY (`ID`),
				UNIQUE KEY `LOGIN` (`LOGIN`)

			  ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
			self::getInstance()->ReadWrite($TxSQL,true,null,true,true);
			$Tx[] = "OK\n";

			$Tx[] = "Création de l'utilisateur par défaut : pharmcp / microcp ...";
			//Création de l'utilisateur par défaut
			$TxSQL="SELECT * FROM `".self::getInstance()->MasterDataBase."`.`utilisateur` WHERE LOGIN='pharmcp'";
			$Res=self::getInstance()->ReadWrite($TxSQL,false,null,true,true);
			if ($Res->num_rows==0){
				$TxSQL="INSERT INTO `".self::getInstance()->MasterDataBase."`.`utilisateur` (NOM,PRENOM,ADRESSE,TEL,LOGIN,PASSWORD,DATEENTREE,DATECREATION,HEURECREATION,NIVEAUACCES,PROFILE) VALUES ('Admin','Admin','', '','pharmcp','microcp','".date('Y-m-d')."','".date('Y-m-d')."','".date('H:i:s')."',1,'Administrateur')";
				self::getInstance()->ReadWrite($TxSQL,true,null,true,true);
				$Tx[] = "OK\n";
			}else{
				$Tx[] = "L'utilisateur par défaut existe déjà\n";
				//echo "OK\n";
			}

			$Tx[] = "Création de la boutique par défaut : MasterDataBase ...";
			//Création de la boutique/dépot par défaut
			$TxSQL="SELECT * FROM `".self::getInstance()->MasterDataBase."`.`boutique` WHERE ID>0 ";
			$Res=self::getInstance()->ReadWrite($TxSQL,false,null,true,true);
			if ($Res->num_rows==0){
				$db=self::getInstance()->MasterDataBase;
				$TxSQL="INSERT INTO `".$db."`.`boutique` (NOM, Serveur, DBName,DBUser,DBPassword,IsBoutique,DBase,MasterDataBase,IsDepot,IdCompteClient,Visible) 
																					VALUES ('SIEGE ".$mod->Nom."', '".self::$dbserver."', '".$db."', '".self::$dbuser."','".self::$dbpass."','0','".$db."','".$db."',1,0,1)";
				self::getInstance()->ReadWrite($TxSQL,true,null,true,true);
				$Tx[] = "OK\n";
			}else{
				$Tx[] = "Boutique par défaut existe déjà\n";
				//echo "OK\n";
			}

			$Rep->OK=$Created ? 1 : 0 ;
			$Rep->Contenue = implode("\n",$Tx) ;
			self::$Log->AddToLog("Reponse Creation Master DB: ".json_encode($Tx));
			$Rep->SendAsJSON();

		}
		return $Created ;
	}

	/**
	 * Permet de récupérer la version du package à partir du composer.json ou composer.lock
	 * @return string
	 */
	public static function getVersion(): string
    {
        $MY_VERSION="1.2.6";
        // Chercher le composer.json du package CLI lui-même
        $composerJson = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'composer.json';
        if (file_exists($composerJson)) {
            $data = json_decode(file_get_contents($composerJson), true);
            if (!empty($data['version'])) return $data['version'];
        }

        // Fallback : lire depuis le composer.lock du projet hôte
        $lockFile = "./". 'composer.lock';
        if (file_exists($lockFile)) {
            $lock = json_decode(file_get_contents($lockFile), true);
            foreach ($lock['packages'] ?? [] as $pkg) {
                if ($pkg['name'] === 'nabysyphpapi/xnabysygs') {
                    return ltrim($pkg['version'], 'v');
                }
            }
        }
        return $MY_VERSION ; // Dernier recours
    }

	/**
	 * Convertit un texte en carmel case
	 * @param string $text 
	 * @return string 
	 */
	public static function toCamelCase(string $text): string {
		// 1. Remplacer les tirets (-) et les espaces ( ) par un espace standard (pour ucwords).
		$text = str_replace(['-', ' '], ' ', $text);
		
		// 2. Mettre en majuscule la première lettre de chaque mot.
		// NOTE : ucwords() est sensible à la locale et peut nécessiter mb_convert_case(MB_CASE_TITLE) 
		// si vous travaillez avec des caractères spéciaux, mais la version simple suffit ici.
		$text = ucwords($text);
		
		// 3. Supprimer tous les espaces restants.
		$text = str_replace(' ', '', $text);

		// 4. Mettre la première lettre de la chaîne résultante en minuscule (si vous voulez du 'lowerCamelCase').
		// Si vous voulez garder la première lettre en majuscule (UpperCamelCase/PascalCase), vous pouvez sauter cette étape.
		// $text = lcfirst($text); 
		
		return $text;
	}

	public function ChargeInfos(xBoutique $StartBoutique=null){
		$postData=$this->ConvertBodyPostToArray();
		$PARAM=$_REQUEST;
		//On charge la boutique par défaut qui est le Depot
		//self::$Log->Write("Chargement des Données du Dépot...");
		//var_dump($PARAM);//exit;
		if(isset($StartBoutique)){
			$this->MaBoutique=$StartBoutique ;
		}elseif(!self::$TECHNOWEB_ACTIVE){
			$this->MaBoutique=new xBoutique($this,0);
			$Depot=$this->MaBoutique->GetDepot();
			
			//var_dump($Depot);
			if (isset($Depot)){
				if ($Depot->Id>0){
					$this->MaBoutique=$Depot;
					$CanAdd=true;
					if(count(self::$ListeBoutique)){
						foreach (self::$ListeBoutique as $Bout) {
							if($Bout->Id == $Depot->Id){
								$CanAdd=false;
								break;
							}
						}
					}
					if($CanAdd){
						self::$ListeBoutique[]=$Depot ;
					}
				}
			}
		}

		if(!isset($this->MaBoutique) && self::$TECHNOWEB_ACTIVE){
			$this->MaBoutique = new xBoutique($this);
			if(!$this->MaBoutique->TableExisteInDataBase()){
				xNAbySyGS::$Log->AddToLog("Création de la Table Boutique dans la base du client TechnoWEB ".$this->db_serveur.".".$this->MaBoutique->FullTableName() ) ;
				echo "Création de la Table Boutique dans la base du client TechnoWEB";
				$this->MaBoutique->FlushMeToDB();
			}
		}
		if($this->MaBoutique->Id == 0 && $this->MaBoutique->AutoCreate){
			$this->MaBoutique->IdCompteClient=0;
			$this->MaBoutique->Nom = $this->MODULE->MCP_CLIENT;
			$this->MaBoutique->Serveur = $this->db_serveur;
			$this->MaBoutique->DBName = $this->DataBase;
			$this->MaBoutique->DBUser = $this->db_user;
			$this->MaBoutique->DBPassword = $this->db_pass;
			$this->MaBoutique->ACTIF = 1;
			$this->MaBoutique->IMP_LIGNE="";
			$this->MaBoutique->IsBoutique=0; //Depôt Mère
			if(!self::$TECHNOWEB_ACTIVE){
				$this->MaBoutique->Enregistrer();
			}
		}
		
		if(!self::$TECHNOWEB_ACTIVE){
			//$LstB=$this->MaBoutique->ChargeListe("ID <> ".$Depot->Id,null,"ID");
			$TxSQL = "select ID from `".$this->MasterDataBase."`.boutique where ID<>0 ";
			$LstB = $this->ReadWrite($TxSQL,false,null,true,true);
			
			if($LstB->num_rows){
				while($rw = $LstB->fetch_assoc()){
					//$Bout = new xBoutique($this,(int)$rw['ID'],false);
					if((int)$rw['ID']){
						$Bout = new xBoutique($this,(int)$rw['ID'],false);
						$this->Boutiques[] = $Bout ;
						$CanAdd=true;
						if(count(self::$ListeBoutique)){
							foreach (self::$ListeBoutique as $BoutP) {
								if($Bout->Id == $BoutP->Id){
									$CanAdd=false;
									break;
								}
							}
						}
						if($CanAdd){
							//var_dump("Ajout de ".$Bout->Nom);
							self::$ListeBoutique[] = $Bout ;
						}
					}
				}
			}
		}

		if (isset($_REQUEST['TOKEN'])){
			$_REQUEST['Token']=$_REQUEST['TOKEN'] ;
		}
		if (isset($_REQUEST['token'])){
			$_REQUEST['Token']=$_REQUEST['token'] ;
		}

		if(isset($_REQUEST['Token']) && trim($_REQUEST['Token']) !='' ){
			if($this->DesableTokenCheckingOnLoad){
				//Token fournit alors on réactive l'Authentification du Token
				$this->DesableTokenCheckingOnLoad = false ;
			}
		}

		if (isset($_REQUEST['IDPOSTE'])){
			$this->IdPosteClient=$_REQUEST['IDPOSTE'] ;
		}
		if (isset($_REQUEST['IdPoste'])){
			$this->IdPosteClient=$_REQUEST['IdPoste'] ;
		}
		if (isset($_REQUEST['NOMPOSTE'])){
			$this->NomPosteClient=$_REQUEST['NOMPOSTE'] ;
		}
		if (isset($_REQUEST['NomPoste'])){
			$this->NomPosteClient=$_REQUEST['NomPoste'] ;
		}

		$IdUtilisateur=null;
		
		if (isset($_REQUEST['Token']) && !$this->DesableTokenCheckingOnLoad){
			$Auth=new xAuth($this) ;
			//echo 'je cherche ici NAbySyMain...' ;
			$Usr=$Auth->DecodeToken($_REQUEST['Token']);
			if (isset($Usr)){
				$TxClass=get_class($Usr);
				if ($TxClass !== 'xErreur' && $TxClass !== 'NAbySy\xErreur'){
					if(is_string($Usr->user_data)){
						try {
							$vUsrD = json_decode($Usr->user_data);
							if($vUsrD){
								$Usr->user_data = $vUsrD ;
								//var_dump($Usr);
								//exit;
							}
						} catch (\Throwable $th) {
							//throw $th;
						}
					}
					$IdUtilisateur=$Usr->user_id ;
					$this->IdPosteClient=(int)($Usr->IdPoste ?? 0);
					if (isset($Usr->NomPoste) && $Usr->NomPoste !== ''){
						$this->NomPosteClient=(string)$Usr->NomPoste;
					}
				}else{
					$this->AllowCORS();
					http_response_code(401); 
					if($Usr instanceof xErreur){
						$Usr->SendAsJSON();
					}else{
						$Err = new xErreur();
						$Err->TxErreur="Token absent ou inconnue" ;
						$Err->OK=0;
						$Err->Source="nabysy" ;
						$Err->SendAsJSON();
					}
					exit ;
				}
			}
			
		}

		if (isset($IdUtilisateur)){
			$IdUser=$IdUtilisateur ;
			$this->User=new xUser($this,$IdUser,self::GLOBAL_AUTO_CREATE_DBTABLE,null) ;
			$Auth=new xAuth($this) ;
			$this->UserToken=$Auth->GetToken($this->User);
		}
		
		if (isset($_REQUEST['IdUser']) && (self::$NO_AUTH || self::isRunFromCLI())){
			// Réservé au développement (NO_AUTH) et à la CLI : jamais en production
			$IdUser=(int)$_REQUEST['IdUser'] ;
			$this->User=new xUser($this,$IdUser) ;
			$Auth=new xAuth($this) ;
			$this->UserToken=$Auth->GetToken($this->User);
		}

		if(!self::$TECHNOWEB_ACTIVE){
			$this->Parametre = new xORMHelper($this,1,true,'parametre');
			if(!$this->Parametre->TableExisteInDataBase()){
				//Création de la Table parametre
				self::$Log->AddToLog("Création de la table Paramètre... ".$this->Parametre->FullTableName());
				$ParamDef=new xORMHelper($this,1,false,"parametre", $this->MainDataBase);
				if(!$ParamDef->TableExisteInDataBase()){
					$ParamDef->MONNAIES="FCFA";
					$ParamDef->MONNAIES2="FCFA";
					$ParamDef->Enregistrer();
				}
				$Param=$ParamDef->Clone($this->Parametre->DataBase,true);
				$Param->Enregistrer();
				$this->Parametre = $Param ;
			}
		}
	}		
	

	public function SelectDB($base){
		//global $serveur,$user,$passwd,$bdd,$db_link, $MODULE ;
		if (!isset(self::$db_link)){
			//self::$db_link = mysql_connect($serveur,$user,$passwd);                        // connection serveur
			if (!self::$db_link){
				echo $this->MODULE->Nom."Connexion impossible a la base de donnée sur ".$this->db_serveur." :user=".$this->db_user."\n";
				exit;
			}
		}
		if(!isset($base) || $base ==''){
			$Err= new xErreur;
			$Err->TxErreur = "Imposible de selectionner une base de donnée non définit ";
			if($this->ActiveDebug && self::$LogLevel>3){
				$Err->Source = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,5);
			}
			$Err->SendAsJSON();
		}
		self::$db_link->select_db($base);
		return true;
	}

	public function SelectBoutique(int $IdBoutique){
		$xBoutique=new xBoutique($this,$IdBoutique) ;
		if (isset($xBoutique)){
			if ($xBoutique->Id>0){
				$this->MaBoutique=$xBoutique ;
				$this->SelectDB($xBoutique->DBName) ;
				return true ;
			}
		}
		return false ;
	}

	public static function SelectDefautBoutique(int $IdBoutique){
		$xBoutique=new xBoutique(self::$Main,$IdBoutique) ;
		if (isset($xBoutique)){
			if ($xBoutique->Id>0){
				self::$Main->MaBoutique=$xBoutique ;
				self::$Main->SelectDB($xBoutique->DBName) ;
				return true ;
			}
		}
		return false ;
	}

	/**
	 * Retourne la Boutique ayant le Id = IdBoutique.
	 * Si IdBoutique = 0, La fonction retourne le dépôt
	 * @param int $IdBoutique 
	 * @return null|xBoutique 
	 * @throws Exception 
	 */
	public static function GetBoutiqueByID(int $IdBoutique):null|xBoutique{
		$nab=self::getInstance();
		if(isset(self::$ParentNAbySy)){
			$nab = self::$ParentNAbySy ;
		}
		$Bout=$nab->GetBoutique($IdBoutique);
		return $Bout ;
	}

	/**
	 * Retourne la première boutique utilisant le nom de la base de donnée passée en paramètre
	 * @param string $DataBaseToFind 
	 * @return null|xBoutique 
	 */
	public static function GetBoutiqueByDataBase(string $DataBaseToFind):null|xBoutique{
		$nab=self::$ParentNAbySy;
		if(!isset($nab)){
			return null ;
		}
		$Bout=null;
		foreach ($nab->Boutiques as $BoutPresent) {
			if(strtolower($BoutPresent->DBname) == strtolower($DataBaseToFind) 
				|| strtolower($BoutPresent->DBase) == strtolower($DataBaseToFind) ){
				$Bout = $BoutPresent;
				break;
			}
		}
		return $Bout ;
	}

	public function ReadSQLArray($SQL,$Debug=true){
		$MySQLReponse=$this->ReadWrite($SQL,null,null,$Debug) ;
		$Reponse=self::EncodeReponseSQL($MySQLReponse) ;
		return $Reponse ;
	}

	public function ReadWrite($SQL,$NoReponse=false,$InsertTable=null,$DEBUG=true, bool $UseMasterDBLink=false){
		$IsOK=false ;
		$TxBout="MAIN" ;
		if (isset($this->MaBoutique)){
			$TxBout=$this->MaBoutique->DBName ?? "MAIN" ;
		}
		$logFolder=self::CurrentFolder(true).'log';
		if (!is_dir($logFolder)){
			try{
				mkdir($logFolder,0777,true) ;
			}catch (Exception $e){
				$Dat=date("Y-m-d");
				$Tim=date("H:i:s");
				$FicheExecption=$logFolder."/SysFileError".$TxBout.date('mY').".csv" ;
				$F= fopen($FicheExecption, 'a');			
				$TxT=$Dat.";".$Tim.";".$e->getMessage().";" ;
				$TxT .="\r\n" ;				
				fputs($F, $TxT);
				fclose($F);
				//echo 'Erreur: '.$e->getMessage();
				exit;
			}
		}

		$Fichier=$logFolder."/DebugLOG".$TxBout.date('mY').".csv" ;
		$FichierError=$logFolder."/DebugLOGError".$TxBout.date('mY').".txt" ;	

		$req=null;
		try{
			//$vSQL=self::$db_link->real_escape_string($SQL) ;
			if($UseMasterDBLink){
				$req=self::$master_db_link->query($SQL);
			}else{
				$req=self::$db_link->query($SQL);
			}
		} catch(Exception $e) {
			$error=$e->getMessage() ;
			$Dat=date("Y-m-d");
			$Tim=date("H:i:s");
			$FicheExecption=$logFolder."/SQLiException".$TxBout.date('mY').".csv" ;
			$F= fopen($FicheExecption, 'a');			
			$TxT=$Dat.";".$Tim.";".$error.";" ;
			$TxT .="\r\n" ;	
			$TxT .="REQUETTE SOURCE: ".$SQL."\r\n" ;				
			fputs($F, $TxT);
			fclose($F);

			if($this->ActiveDebug || self::$LogLevel>4){
				header('Content-Type: application/json');
				$tDebug=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,2);
				$vTrace=$tDebug[1];
				echo json_encode(["src" => $vTrace['file']." LINE ".$vTrace['line'] , "error" => "SQL Error: " . $e->getMessage(), "sql" => $SQL, "trace" => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,5)]);
				exit;
			}
		}		

		if (!$req) {
			
			$Dat=date("Y-m-d");
			$Tim=date("H:i:s");
			$IpClient=$_SERVER['REMOTE_ADDR'];
			$PortClient=$_SERVER['REMOTE_PORT'];
			//$NomBoutique=$this->MaBoutique->Nom ;
			$Tache ="ERREUR SYSTEME - READWRITE SQL" ;
			if($UseMasterDBLink){
				$Note= self::$master_db_link->error ;
			}else{
				$Note= self::$db_link->error ;
			}
			$Fichier=$FichierError ;
			// 1 : on ouvre le fichier
			$monfichier = fopen($Fichier, 'a');
			if ($monfichier !== false) {
				$TxT=$Dat.";".$Tim.";".$SQL.";".$Note ;
				$TxLog=str_replace("\n","",$TxT) ;
				$TxLog=str_replace("\r\n","",$TxLog) ;
				$TxLog=str_replace("\r","",$TxLog) ;
				$TxT=$Dat.";".$Tim.";".$TxLog."\r\n" ;				
				fputs($monfichier, $TxT);
				// 2 : on fera ici nos opérations sur le fichier...
				// 3 : quand on a fini de l'utiliser, on ferme le fichier
				fclose($monfichier);
			}

			//En cas d'erreur on l'inscrit dans le journal systeme
			$ChampDate="DateEnreg" ;
			$ChampHeure="HeureEnreg" ;
			$ChampOperation = "OPERATION" ;
			$MyDB=new xDB($this) ;
			if(!$MyDB->ChampsExiste("journal",$ChampDate,$this->MainDataBase)){
				if($MyDB->ChampsExiste("journal","Date",$this->MainDataBase)){
					$ChampDate="Date" ;
					$ChampHeure="Heure" ;
					$ChampOperation = "Tache" ;
				}
			}
			if(!$MyDB->ChampsExiste("journal","IdUtilisateur",$this->MainDataBase)){
				$MyDB->AlterTable("journal","IdUtilisateur","VARCHAR(255)","ADD","0",$this->MainDataBase) ;
			}
			
			$ErrSQL="insert into ".$this->MasterDataBase.".journal (`".$ChampDate."`,`".$ChampHeure."`,`".$ChampOperation."`,`NOTE`) values(
			'".$Dat."','".$Tim."','".$Tache."','".$Note."')" ;
			if($UseMasterDBLink){
				$OkErr=self::$master_db_link->query($ErrSQL);
			}else{
				$OkErr=self::$db_link->query($ErrSQL);
			}

			if(self::$LogLevel>2){
				$Err=new xErreur();
				$Err->Extra="Requête SQL exécutée : ".$SQL ;
				$Err->TxErreur=$Note ;
				$Err->Source=__FUNCTION__." dans ". __FILE__." à la ligne ". __LINE__ ;
				$Err->SendAsJSON(false);
			}

			if (!$OkErr){
				echo "<h1>Erreur Critique dans le module NAbySyGS, contacter l'administrateur svp !</br>".
				$UseMasterDBLink ? self::$master_db_link->error : self::$db_link->error."</br></h1>" ;
				exit ;
			}
		}
		//$req=mysql_query($SQL,self::$db_link) ;
		if (!$req)
				{
					echo $this->MODULE->Nom.": Exécution SQL impossible\n";
					return false;
				}
		
		if(is_bool($req)){
			$NoReponse=true;
		}
		if (!$NoReponse){
			$nb_total_ligne=$req->num_rows;                     // Nombre total de ligne	
		}
		else{
			if (isset($InsertTable)){
					if($UseMasterDBLink){
						$last_id = self::$master_db_link->insert_id ;
					}else{
						$last_id = self::$db_link->insert_id ;
					}
					$req=$last_id ;
				}
			}
		
		if ($this->ActiveDebug){
			if (!is_dir($logFolder)){
				mkdir($logFolder,0777,true) ;
			}
			if ($DEBUG){
				$ignoreRequete=self::$RequetteToIgnoreInLOG;
				if(self::$LOG_ALL_SQL_REQUETE){
					$ignoreRequete=array();
				}
				$CanLog=true;
				foreach($ignoreRequete as $ignore){
					$ignore = strtolower($ignore." ");
					$requette = trim($SQL);
					$requette = strtolower($requette);
					if ( substr($requette,0,strlen($ignore)) == $ignore){
						$CanLog=false;
					}
				}
				// 1 : on ouvre le fichier
				try {	
					if ($CanLog){
						//echo "Ouverture du fichier ".$Fichier." par ".exec('whoami');				
						$monfichier = fopen($Fichier, 'a');
						if ($monfichier !== false) {
							$Dat=date("Y-m-d");
							$Tim=date("H:i:s");
							$TxLog=str_replace("\n","",$SQL) ;
							$TxLog=str_replace("\r\n","",$TxLog) ;
							$TxLog=str_replace("\r","",$TxLog) ;
							$TxT=$Dat.";".$Tim.";".$TxLog."\r\n" ;	
							fputs($monfichier, $TxT);
							// 2 : on fera ici nos opérations sur le fichier...
							// 3 : quand on a fini de l'utiliser, on ferme le fichier
							fclose($monfichier);
						}
					}
				}
				catch(\Throwable $e){
					echo "Erreur systeme de fichier sur ".$Fichier.". ".$e->getMessage() ;
				}				
			}
		}
		
		return $req ;
	}	 

	public function AddToJournal($login=null,$IdTechnicien=null,$Tache='',$Note='', 
		?xBoutique $Boutique=null, ?int $IdProduit=null){
		//$this->MODULE ;
		if (!isset($login)){
			$login="SYSTEME NABYSY" ;
			if (isset($this->User)){
				if ($this->User->Id>0){
					$login=$this->User->Login;
					$IdTechnicien=$this->User->Id ;
				}
			}
		}
		if(!isset($IdTechnicien)){
			$IdTechnicien=0 ;
		}

		$Dat=date("Y-m-d");
		$Tim=date("H:i:s");
		$IpClient=$_SERVER['REMOTE_ADDR'] ?? '';
		$PortClient=$_SERVER['REMOTE_PORT'] ?? 0;
		$IdJ=0 ;
		$OK=false;
		$NomETS=$this->MODULE->Nom ;
		$Note="[".$NomETS."] ".$Note ;
		$login=self::$db_link->real_escape_string($login);
		$Note=self::$db_link->real_escape_string($Note);
		$Tache=self::$db_link->real_escape_string($Tache);
		
		$ChampDate="DateEnreg" ;
		$ChampHeure="HeureEnreg" ;
		$ChampOperation = "OPERATION" ;
		$ChampPortClient = "PortClient";
		$MyDB=new xDB($this) ;

		$JournalDB=$this->MainDataBase;
		if($Boutique && trim($Boutique->DBName) !==''){
			$JournalDB = $Boutique->DBName;
		}
		if(self::$TECHNOWEB_ACTIVE){
			$JournalDB = $this->DataBase;
		}

		if(!$MyDB->ChampsExiste("journal",$ChampDate,$JournalDB)){
			if($MyDB->ChampsExiste("journal","Date",$JournalDB)){
				$ChampDate="Date" ;
				$ChampHeure="Heure" ;
				$ChampOperation = "Tache" ;
			}
		}

		if(!$MyDB->ChampsExiste("journal","Login",$JournalDB)){
			$MyDB->AlterTable("journal","Login","VARCHAR(255)","ADD","",$JournalDB) ;
		}
		if(!$MyDB->ChampsExiste("journal","IdUtilisateur",$JournalDB)){
			$MyDB->AlterTable("journal","IdUtilisateur","VARCHAR(255)","ADD","0",$JournalDB) ;
		}
		//$MyDB->AlterTable("journal","IdUtilisateur","VARCHAR(255)","CHANGE","0",$JournalDB) ;

		if(!$MyDB->ChampsExiste("journal","IP",$JournalDB)){
			$MyDB->AlterTable("journal","IP","VARCHAR(255)","ADD","0.0.0.0",$JournalDB) ;
		}
		
		if(!$MyDB->ChampsExiste("journal",$ChampPortClient,$JournalDB)){
			$MyDB->AlterTable("journal",$ChampPortClient,"INT(11)","ADD","0",$JournalDB) ;
		}
		if(!$MyDB->ChampsExiste("journal","IDPRODUIT",$JournalDB)){
			$MyDB->AlterTable("journal","IDPRODUIT","int(11)","ADD","0",$JournalDB) ;
		}

		$sqljo="INSERT INTO ".$JournalDB.".journal (".$ChampDate.", ".$ChampHeure.",Login, IdUtilisateur, IP, ".$ChampPortClient.", ".$ChampOperation.",Note) VALUES ('$Dat','$Tim','$login', '$IdTechnicien','$IpClient','$PortClient','$Tache','$Note')"; 
		$reqJ=$this->ReadWrite($sqljo,true,'journal',false) ;
		if (!$reqJ)
			{
				echo $this->MODULE->Nom."Erreur interne du journal système ...".$reqJ ;
			}
		else{
			if(isset($IdProduit)){
				$sqljo="UPDATE ".$JournalDB.".journal SET IDPRODUIT='$IdProduit' WHERE ID='$reqJ'"; 
				$reqUP=$this->ReadWrite($sqljo,true,'journal',false) ;
				if (!$reqUP)
					{
						echo $this->MODULE->Nom."Erreur interne du journal système (update IDPRODUIT)...".$reqUP ;
					}
			}
			//echo $this->MODULE->Nom."N°Enregistrement Journal système ...".$reqJ ;
			
		}
		
		return $reqJ;
	}
	
	
	public function ConvertToUTF8($text) { 
		
		$text = htmlentities($text, ENT_NOQUOTES, "UTF-8");
		$text = htmlspecialchars($text); 
		return $text; 
	}
	
	public function CleanString($Text){
		$Text = str_replace(' ', '-', $Text); // Replaces all spaces with hyphens.

		return preg_replace('/[^A-Za-z0-9\-]/', '', $Text); // Removes special chars.
	}
	
	/* Retourne l'Heure UTC */
	public Function HeureUTC(){
		$tz = new DateTimeZone('utc');
		$DateServeur= new DateTime(date('Y-m-d H:i:s'));
		$DateServeur->setTimezone($tz);
		
		$Heure=$DateServeur->format('H:i:s') ;
		return $Heure;		
	}

	/**
	 * Retourne la Date UTC
	 * @param bool $FormatFR 
	 * @return string 
	 */
	public Function DateUTC($FormatFR=false){
		$tz = new DateTimeZone('utc');
		$DateServeur= new DateTime(date('Y-m-d H:i:s'));
		$DateServeur->setTimezone($tz);
		
		$DateT=$DateServeur->format('Y-m-d') ;
		if ($FormatFR){
			$DateT=$DateServeur->format('d-m-Y') ;
		}
		return $DateT;		
	}
	
	public function ReadConfig($Id=0){
		if (isset($_REQUEST['Token']) && !$this->DesableTokenCheckingOnLoad){
			$Token=$_REQUEST['Token'] ;
			$Auth=new xAuth($this);
			$UserToken=$Auth->DecodeToken($Token) ;
			//var_dump($UserToken)."</br>" ;
			$Err=new xErreur();
			if (!isset($UserToken)){
				$Err->TxErreur="Utilisateur introuvable !" ;
				$Err->OK=0;
				http_response_code(401);
				$Err->SendAsJSON();
				exit ;
			}
			if ($UserToken instanceof xErreur){
				$Err=$UserToken ;
				http_response_code(401);
				$Err->SendAsJSON();
				exit ;
			}
			
			$CanLoad=true;
			$IdBoutToken = (int)($UserToken->IdBoutique ?? $UserToken->boutique_id ?? 0);
			if(isset($this->User) && $this->User->Id == $UserToken->user_id && $this->User->Boutique->Id == $IdBoutToken){
				$CanLoad=false;
			}
			if($CanLoad){
				//var_dump(xNAbySyGS::$TECHNOWEB_ACTIVE);
				//var_dump(debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3));exit;
				$this->User=new xUser($this,$UserToken->user_id) ;
			}	
		}
	}

	public function GetSite(){
		$url=$_SERVER['REQUEST_URI'] ;
		$chem=parse_url($url);
		$path = explode("/",$chem['path']);
		$n=0 ;
		$site="" ;
		if (count($path)>0){
			$site=$path[1] ;
		}
		return $site ;
	}
	
	public function SaveToFile($Infos){
		// 1 : on ouvre le fichier
		$Fichier="log/DumpData".date('mY').".csv" ; ;
		$Fichier="log/DumpData".date('mY').".txt" ; ;
		$monfichier = fopen($Fichier, 'a+');
		$Dat=date("Y-m-d");
		$Tim=date("H:i:s");
		fclose($monfichier);
	}

	/**
	 * Transforme un résultat MySQLi en Tableau de Donnée
	 * @param mysqli_result $Reponse : Le résultat MySQL
	 * @return array : Le resultat sous forme de tableau d'association
	 */
	public static function EncodeReponseSQL($Reponse){
		$Liste=array();
		if ($Reponse){
			while ($row = $Reponse->fetch_assoc()) {
				//array_push($Liste,$row);
				$Liste[]=$row;
			}
		}
		return $Liste ;		
	}

	/**
	 * Transforme un résultat MySQLi en Tableau de donnée numerotée de 0 à i élément.
	 */
	public function SQLToArrayNumerable($Reponse){
		$i=0;
		$Retour=null;
		while($data =$Reponse->fetch_assoc()){
			$Retour[$i]=$data; 
			$i++;
		}
		return $Retour ;
	}

	public static function utf8ize( $mixed ) {
		if (is_array($mixed)) {
			foreach ($mixed as $key => $value) {
				$mixed[$key] = self::utf8ize($value);
			}
		} elseif (is_string($mixed)) {
			return mb_convert_encoding($mixed, "UTF-8", "UTF-8");
		}
		return $mixed;
	}
	public static function EscapedForJSON($value){
		$escapers = array("\\", "/", "\"", "\n", "\r", "\t", "\x08", "\x0c");
		$replacements = array("\\\\", "\\/", "\\\"", "\\n", "\\r", "\\t", "\\f", "\\b");

		return self::utf8ize($value) ;
	}

	/**
	 * Convertir l'encodage d'une variable dans un format déterminé par targetEnconding
	 * @param mixed $mixed 
	 * @param string $targetEncoding 
	 * @return array|string|false|mixed 
	 */
	public static function encodeTextTo($mixed, string $targetEncoding = 'ISO-8859-1') {
		if (is_array($mixed)) {
			foreach ($mixed as $key => $value) {
				$mixed[$key] = self::encodeTextTo($value, $targetEncoding);
			}
		}else{
			$currentEncoding = mb_detect_encoding($mixed, mb_detect_order(), true);
			if ($currentEncoding !== $targetEncoding) {
				return mb_convert_encoding($mixed, $targetEncoding, $currentEncoding);
			}
		}
		return $mixed;
	}

	/**
	 * Function Convertion SQLToJSON: Utilisé pour Convertir un resultat MySQLi en objet serialisé JSon
	 * @param mysqli_result|object $RS
	 * @return string JSON string
	 */
	public static function SQLToJSON($RS){
		if (!isset($RS)){
			return "[]" ;
		}
		$Reponse=$RS ;
		if (!is_array($RS)) {
			$Reponse=self::EncodeReponseSQL($RS);
			return $Reponse ;
		}
		//var_dump($Reponse) ;
		$vReponse=[];
		$Rep=json_encode($RS) ;
		foreach ($Reponse as $key => $Ligne){
			//var_dump($Reponse) ;
			if (is_array($Reponse[$key])){
				$Tableau=$Reponse[$key] ;
				//var_dump($Tableau) ;
				$rw=[] ;
				foreach ($Tableau as $key => $Ligne){
					if (isset($Tableau[$key])){						
						//print_r($Tableau[$key]);
						$rw[$key]=$Tableau[$key] ;
						
					}
				}
				$vReponse[]=$rw ;
				$Rep=json_encode($vReponse) ;  
			}else{
				$rw=[] ;
				//$rw[$key]=$Ligne[$key] ;
				//$vReponse[]=$Ligne ;
				if (isset($Reponse[$key])){
					$vReponse[$key]=$Ligne ;
				}
				$Rep=json_encode($vReponse) ;
				
			}
			//print_r($Reponse[$key])	 ;
			
		} 
		//print_r($Rep) ;
		return $Rep ;
	}

	public function TableExiste($Table){
		$TxSQL="SHOW TABLES like '".$Table."'" ;
		$reponse=$this->ReadWrite($TxSQL,null,null,false);
		if (count($reponse->fetch_all())>=1){
			return true;
		}
		return false;
	}

	public function CreateTable($NomTable){
		$ChampID="ID";
		$TxSQL="CREATE TABLE `".$NomTable."` (
			ID INT(11) AUTO_INCREMENT PRIMARY KEY 
			)" ;
		$ok=$this->ReadWrite($TxSQL,true,null,false) ;
		return $ok ;
	}

	public function AlterTable($NomTable,$NomChamp,$TypeVar='VARCHAR(255)',$AddOrChange='ADD',$ValDefaut=''){
		$TxSQL="ALTER TABLE ".$NomTable." ".$AddOrChange." ".$NomChamp." ".$TypeVar." NOT NULL DEFAULT '".$ValDefaut."' " ;
		$ok=$this->ReadWrite($TxSQL,true,null,false) ;
		return true;
	}

	public static function FormatNB($nombre,$lang="fr", int $arrondie = 2){
		if ($lang=="fr" or $lang=="FR"){
			$nb = number_format($nombre, $arrondie, ',', ' ');
		}
		if ($lang=="us" or $lang=="US"){
			$nb = number_format($nombre, $arrondie, '.', ',');
		}
		return $nb ;

	}

	function Select($sql) {

		$resultv=$this->ReadWrite($sql,null,null,false);
		if (!$resultv) {
			printf("Erreur SQL !<br> %s <br> %s\n", $sql,self::$db_link->error);
		}
		
		$tab_resultat=null;
		$i=0;
		while($data =$resultv->fetch_assoc()){
			$tab_resultat[$i]=$data; 
			$i++;
		}	
		return $tab_resultat;
	}

	function update($sql){	
		$mysqli = self::$db_link;
		$result=$mysqli->query($sql) ;
		if (!$result) {
			printf("Erreur SQL !<br> %s <br> %s\n", $sql, $mysqli->error);
		}
		$i=$mysqli->insert_id;
		//* Monitoring des requetes dans NAbysyGS
		if (isset($nabysy)){
			$Tache="REQUETE SQL - NAbySyGS";
			$Note=$sql ;
			$User ='NAbySyGS"' ;
			if ($_SESSION['user']){
				$User=$_SESSION['user'] ;
			}
			$nabysy->MaBoutique->AddToJournal($Tache,$Note) ;
		}	
		 
		return $i;
	} 

	/**
	 * Class casting: Utilisé pour dupliquer un objet (Class)
	 *
	 * @param string|object $destination
	 * @param object $sourceObject
	 * @return object
	 */
	function Cast($destination, $sourceObject):object
	{
		if (is_string($destination)) {
			$destination = new $destination();
		}
		$sourceReflection = new ReflectionObject($sourceObject);
		$destinationReflection = new ReflectionObject($destination);
		$sourceProperties = $sourceReflection->getProperties();
		foreach ($sourceProperties as $sourceProperty) {
			$sourceProperty->setAccessible(true);
			$name = $sourceProperty->getName();
			$value = $sourceProperty->getValue($sourceObject);
			if (is_object($value) && get_class($value) === 'stdClass') {
				$value = $this->Cast($name, $value); // ou autre logique
			}
			// Traitement récursif pour tableaux
			if (is_array($value)) {
				$value = array_map(function ($item) use ($name) {
					if (is_object($item) && get_class($item) === 'stdClass') {
						$className = ucfirst(rtrim($name, 's')); // ex : "users" → "User"
						if (class_exists($className)) {
							return $this->Cast($className, $item);
						}
					}
					return $item;
				}, $value);
			}
			if ($destinationReflection->hasProperty($name)) {
				$propDest = $destinationReflection->getProperty($name);
				$propDest->setAccessible(true);
				$propDest->setValue($destination,$value);
			} else {
				$destination->$name = $value;
			}
		}
		return $destination;
	}

	/**
	 * Charge les modules de gestion dans NAbySyGS stockés dans le dossier gs
	 * @param array $ListeRepertoirGS : Liste des répertoires à charger. Si vide, on charge tous les modules de gestion par défaut de NAbySyGS.
	 */
	public static function LoadModuleGS($ListeRepertoirGS = []){
		$ListeRNatif=[];
		$ListeRNatif[]="boutique" ;
		$ListeRNatif[]="stock" ;
		$ListeRNatif[]="client" ;
		$ListeRNatif[]="facture" ;
		$ListeRNatif[]="comptabilite" ;
		$ListeRNatif[]="panier" ;
		$ListeRNatif[]="userapi" ;

		$RepWork=self::CurrentFolder()."gs" ;
		$ListeR=$ListeRepertoirGS ;
		if(count($ListeR) == 0){
			$ListeR=[];
			// Le '/*' indique qu'on cherche tout le contenu, GLOB_ONLYDIR filtre les dossiers
			$dossiers = glob($RepWork . '*', GLOB_ONLYDIR);
			if($dossiers){
				foreach ($dossiers as $dossier) {
					$ListeR[] = basename($dossier);
				}
			}
			foreach ($ListeRNatif as $moduleNatif) {
				if (!in_array($moduleNatif, $ListeR)) {
					$ListeR[] = $moduleNatif; // Ajoute le module natif manquant à la liste
				}
			}
		}
		
		//On déclare un AutoLoad pour chaque catégorie
		$LstObs=[] ;
		
		foreach ($ListeR as $categorie){
			//var_dump(__NAMESPACE__ . '\\Editor\\') ;
			$dos=$RepWork.'/'.$categorie ;
			if (!is_dir($dos)){
				$retour=mkdir($dos,0777,true);
				if(!$retour){
					$nabysy=self::getInstance();
					self::$Log->AddToLog("Impossible de créer le répertoire de module de gestion: ".$dos);
				}
			}
			$debg=1;
			$AutoLoad=new \NAbySy\AutoLoad\xAutoLoad(self::$Main,$categorie,$RepWork);
			$AutoLoad->Register($LstObs,$debg) ;
			self::$ListeModuleAutoLoader[]=$AutoLoad ;
		}
		//On ajoute les modules de l'application hôte
		$dossierMod = self::CurrentFolder(true)."gs".DIRECTORY_SEPARATOR ;
		if(!is_dir($dossierMod)){
			try {
				$retour = mkdir($dossierMod,0777,true);
				if(!$retour){
					$nabysy=self::getInstance();
					self::$Log->AddToLog("Impossible de créer le répertoire de module de gestion: ".$dossierMod);
				}
			} catch (\Throwable $th) {
				$nabysy=self::getInstance();
				if($nabysy->ActiveDebug){
					throw $th;
				}
			}
		}
		$liste=scandir($dossierMod) ;
		foreach ($liste as $dossier){
			if ($dossier!="." && $dossier!=".." && $dossier!="Thumbs.db"){
				$dos=$dossierMod.$dossier ;
				if (is_dir($dos)){
					$AutoLoad=new \NAbySy\AutoLoad\xAutoLoad(self::$Main,$dossier,$dossierMod);
					$AutoLoad->Register($LstObs,1) ;
					self::$ListeModuleAutoLoader[]=$AutoLoad ;
				}
			}
		}	
	}

	/**
	 * Ajoute un Module de Gestion dans NAbySyGS. Le dossier du module n'existe pas il sera crée dans le dossier gs.
	 * @param string $categorie 
	 * @return bool 
	 */
	public static function AddModuleGS(string $categorie, bool $IsHostAppModule=true):bool{
		$RepWork=self::CurrentFolder()."gs" ;
		if($IsHostAppModule){
			$RepWork=self::CurrentFolder(true)."gs" ;
		}	
		//On déclare un AutoLoad pour chaque catégorie
		$LstObs=[] ;
		//var_dump(__NAMESPACE__ . '\\Editor\\') ;
		$dos=$RepWork.'/'.$categorie ;
		if (!is_dir($dos)){
			mkdir($dos,0777,true);
		}
		$AutoLoad=new \NAbySy\AutoLoad\xAutoLoad(self::$Main,$categorie,$RepWork);
		$AutoLoad->Register($LstObs,1) ;
		self::$ListeModuleAutoLoader[]=$AutoLoad ;
		return true;
	}

	/**
	 * Charge les librairies partagées entre les modules
	 */
	public static function LoadModuleLib($DebugLevel=0){  
			$rep=__DIR__ .DIRECTORY_SEPARATOR."lib" ;
            $rep=str_replace('\\', DIRECTORY_SEPARATOR, $rep) ;
			$requireLogLevel=7;
            if($DebugLevel == 0){
				$DebugLevel = self::$LogLevel ;
			}
            $ListeDossier=[] ;
			$NbModule=0;
            if ($DebugLevel >= $requireLogLevel){
                self::$Log->AddToLog('Repertoire '.$rep.' Existe ? ',$DebugLevel) ;
            }            
            if(self::IsDirectory($rep)){  
                if ($DebugLevel >= $requireLogLevel){
                    self::$Log->AddToLog( 'OUI', $DebugLevel) ;
                }
                if($iteration = opendir($rep)){  
                    
                    while(($dos = readdir($iteration)) !== false)  
                    {  
                        if($dos != "." && $dos != ".." && $dos != "Thumbs.db")  
                        {  
                            $pathfile=$rep.DIRECTORY_SEPARATOR.$dos ;
                            if ($DebugLevel >= $requireLogLevel){
                                self::$Log->AddToLog( 'Repertoire Module '.$pathfile.' ? ', $DebugLevel) ;
                            }
                            if (is_dir($pathfile)){
                                $NbModule ++;
                                if ($DebugLevel >= $requireLogLevel){
                                    self::$Log->AddToLog( 'Librairie trouvé: '.$dos, $DebugLevel) ;
                                }
                                //Repertoir nom de module
                                if ($DebugLevel >= $requireLogLevel){
                                    self::$Log->AddToLog( 'OUI', $DebugLevel) ;
                                }
                                $Mod=[];
                                $Mod[0]=$dos ;
                                $Mod[1]=$pathfile ;
                                $ListeDossier[]=$Mod ;                                
                            }else{
                                if ($DebugLevel >= $requireLogLevel){
                                    self::$Log->AddToLog( 'NON', $DebugLevel) ;
                                }
                            }
                        }
                    }
                    closedir($iteration);  
                }  
            }else{
                if ($DebugLevel >= $requireLogLevel){
                    self::$Log->AddToLog( 'NON', $DebugLevel) ;
                }
            }
            
			foreach ($ListeDossier as $Librairie){
				$FichierInterface=$Librairie[1].DIRECTORY_SEPARATOR.$Librairie[0].".i.php" ;
				if (file_exists($FichierInterface)){
					include_once $FichierInterface ;
				}else{
					self::$Log->AddToLog($FichierInterface." introuvable");
					$Tache="ERREUR CHARGEMENT DES LIBRAIRIES";
					$Note=$FichierInterface." introuvable";
					$TxSQL="select * from journal j where j.Note like '%".$Note."%' and j.DateEnreg = '".date('Y-m-d')."'";
					$Lst=self::$Main->ReadWrite($TxSQL);
					if ($Lst->num_rows==0){
						self::$Main->AddToJournal('SYSTEME',0,$Tache,$Note);
					}
				}
			}

			$rep=self::CurrentFolder(true)."lib" ;
            $rep=str_replace('\\', DIRECTORY_SEPARATOR, $rep) ;
            
            $ListeDossierH=[] ;
            if ($DebugLevel >= $requireLogLevel){
                self::$Log->AddToLog('Repertoire '.$rep.' Existe ? ',$DebugLevel) ;
            }            
            if(self::IsDirectory($rep)){  
                if ($DebugLevel >= $requireLogLevel){
                    self::$Log->AddToLog( 'OUI', $DebugLevel) ;
                }
                if($iteration = opendir($rep)){  
                    
                    while(($dos = readdir($iteration)) !== false)  
                    {  
                        if($dos != "." && $dos != ".." && $dos != "Thumbs.db")  
                        {  
                            $pathfile=$rep.DIRECTORY_SEPARATOR.$dos ;
                            if ($DebugLevel >= $requireLogLevel){
                                self::$Log->AddToLog( 'Repertoire Module '.$pathfile.' ? ', $DebugLevel) ;
                            }
                            if (is_dir($pathfile)){
                                $NbModule ++;
                                if ($DebugLevel >= $requireLogLevel){
                                    self::$Log->AddToLog( 'Librairie trouvé: '.$dos, $DebugLevel) ;
                                }
                                //Repertoir nom de module
                                if ($DebugLevel >= $requireLogLevel){
                                    self::$Log->AddToLog( 'OUI', $DebugLevel) ;
                                }
                                $Mod=[];
                                $Mod[0]=$dos ;
                                $Mod[1]=$pathfile ;
                                $ListeDossierH[]=$Mod ;
                            }else{
                                if ($DebugLevel >= $requireLogLevel){
                                    self::$Log->AddToLog( 'NON', $DebugLevel) ;
                                }
                            }
                        }
                    }
                    closedir($iteration);  
                }  
            }else{
                if ($DebugLevel >= $requireLogLevel){
                    self::$Log->AddToLog( 'NON', $DebugLevel) ;
                }
            }
            
			foreach ($ListeDossierH as $Librairie){
				$FichierInterface=$Librairie[1].DIRECTORY_SEPARATOR.$Librairie[0].".i.php" ;
				if (file_exists($FichierInterface)){
					include_once $FichierInterface ;
					$ListeDossier[] = $Librairie ;
				}else{
					if($DebugLevel>= $requireLogLevel){
						self::$Log->AddToLog($FichierInterface." introuvable");
						$Tache="ERREUR CHARGEMENT DES LIBRAIRIES";
						$Note=$FichierInterface." introuvable";
						$TxSQL="select * from journal j where j.Note like '%".$Note."%' and j.DateEnreg = '".date('Y-m-d')."'";
						$Lst=self::$Main->ReadWrite($TxSQL);
						if ($Lst->num_rows==0){
							self::$Main->AddToJournal('SYSTEME',0,$Tache,$Note);
						}
					}
				}
			}
            return $ListeDossier ;
    } 

	/**
	 * Charge les Modules Externes tel que Le module de gestion interagissant via des API dstantes.
	 */
	public static function LoadExternalModuleLib($DebugLevel=0){  
			$rep= self::CurrentFolder(true)."moduleExterne" ;
            $rep=str_replace('\\', DIRECTORY_SEPARATOR, $rep) ;
			if (!file_exists($rep)){
				$Tache="CHARGEMENT DES LIBRAIRIES";
				$Note="SETUP: Création du Dossier ".$rep;
				self::$Main->AddToJournal('SYSTEME','0', $Tache,$Note);
				mkdir($rep,0777,true);
			}
            
            $ListeDossier=[] ;
			$NbModule=0;
            if ($DebugLevel>1){
                self::$Log->AddToLog( 'Repertoire '.$rep.' ? ') ;
            }            
			self::$Log->AddToLog( 'Chargement des Modules dans '.$rep.' ... ') ;

            if(self::IsDirectory($rep)){  
                if ($DebugLevel>1){
                    self::$Log->AddToLog( 'OUI') ;
                }
                if($iteration = opendir($rep)){  
                    
                    while(($dos = readdir($iteration)) !== false)  
                    {  
                        if($dos != "." && $dos != ".." && $dos != "Thumbs.db")  
                        {  
                            $pathfile=$rep.DIRECTORY_SEPARATOR.$dos ;
                            if ($DebugLevel>1){
                                self::$Log->AddToLog( 'Repertoire Module '.$pathfile.' ? ') ;
                            }
                            if (is_dir($pathfile)){
                                $NbModule ++;
                                if ($DebugLevel>1){
                                    self::$Log->AddToLog( 'Librairie trouvé: '.$dos.'') ;
                                }
                                //Repertoir nom de module
                                if ($DebugLevel>1){
                                    self::$Log->AddToLog( 'OUI') ;
                                }
                                $Mod=[];
                                $Mod[0]=$dos ;
                                $Mod[1]=$pathfile ;
                                $ListeDossier[]=$Mod ;                                
                            }else{
                                if ($DebugLevel>1){
                                    self::$Log->AddToLog( 'NON') ;
                                }
                            }
                        }
                    }
                    closedir($iteration);  
                }  
            }else{
                if ($DebugLevel>1){
                    self::$Log->AddToLog( 'NON') ;
                }
            }
            
			self::$ListeModuleExterne=[];
			foreach ($ListeDossier as $Librairie){
				$FichierInterface=$Librairie[1].DIRECTORY_SEPARATOR.$Librairie[0].".i.php" ;
				//var_dump($FichierInterface);
				if (file_exists($FichierInterface)){
					include_once $FichierInterface ;
					try {
						$pre= "NAbySy\Lib\ModuleExterne\\".$Librairie[0];
						$ModClass=new $pre(self::$Main) ;
						if ($ModClass instanceof IModuleExterne){
							//self::$Log->Write("Module externe ".$Librairie[0]." chargé.");
							self::$ListeModuleExterne[]=$Librairie;
							//var_dump("Module externe ".$Librairie[0]." chargé.");
							if($ModClass instanceof IEngineHook){
								self::$ListeModuleWithHook[]=$ModClass ;
							}
						}else{
							self::$Log->Write("La librairie ".$Librairie[0]." n'est pas un module compatible avec NAbySyGS");
						}
					} catch (\Throwable $th) {
						//C'est une Librairie Non Module Externe, par exemple TechnoWeb
					}
					
										
				}else{
					//var_dump($FichierInterface." introuvable");
					$Tache="CHARGEMENT DES LIBRAIRIES";
					$Note="ERREUR: ".$FichierInterface." introuvable";
					$TxSQL="select * from journal j where j.Note like '%".$Note."%' and j.DateEnreg = '".date('Y-m-d')."'";
					$Lst=self::$Main->ReadWrite($TxSQL);
					if ($Lst->num_rows==0){
						self::$Main->AddToJournal('SYSTEME',0,$Tache,$Note);
					}
				}
			}
            return $ListeDossier ;
    }

	/**
	 * Retourne les informations de création de class d'un module externe à partir de son interface
	 * @param string $ModuleName : Nom du Module recherché
	 * @return Object : Une Instance du Module
	 * 
	 */
	public  function GetModuleExterne(string $ModuleName):?object{
		$ModClass=null;
		if (count(self::$ListeModuleExterne)==0){
			return $ModClass;
		}
		foreach (self::$ListeModuleExterne as $Mod){
			if (strtolower($ModuleName)==strtolower($Mod[0])){
				$NewClassModule= "\NAbySy\Lib\ModuleExterne\\".$Mod[0];
				$ModClass=new $NewClassModule($this) ;
				return $ModClass ;
			}
		}
		return $ModClass;
	}

	public static function AddToObserveurListe( xObservGen $ModObserveur):bool{
		if (!isset($ModObserveur)){
			return false ;
		}
		//echo "Origne de l'ajout: </br>";
		//var_dump(debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT,2));

		foreach (self::$ListeModuleObserv as $Obs){
			if (strtolower($ModObserveur->Nom)==strtolower($Obs->Nom)){
				//var_dump(debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT,2));
				return true;
			}
		}
		self::$ListeModuleObserv[]=$ModObserveur ;
		if($ModObserveur instanceof IEngineHook){
			self::$ListeModuleWithHook[]=$ModObserveur ;
		}
		return true ;
	}

	public static function RaiseEvent(string $ClassName,mixed $Arguments=null){
		
		$EventType=null;
		$nArg=$Arguments ;
		$Param=[] ;
		$NbArg=1 ;
		
		$oOrm = null;

		if (is_array($Arguments)){
			$NbArg=count($Arguments) ;
			if (count($Arguments)){
				$EventType=$Arguments[0];
				if(isset($Arguments[2]) && is_object($Arguments[2])){
					$oOrm = $Arguments[2];
				}
				for ($x=0;$x<count($Arguments);$x++){
					$Param[$x]=$Arguments[$x];
				}
			}
		}else{
			$EventType=$Arguments ;
			$Param[0]=$EventType ;
		}
		$TEvent=explode('\\',$EventType);
		$nb=count($TEvent) ;
		if ($nb>0){
			$nb =$nb-1 ;
			$EventType=$TEvent[$nb];
			$Param[0]=$EventType ;
		}
		$oSource = $oOrm ;

		if(self::$running_event_loop && isset(self::$last_event_orm_objet)){
			if(isset($oSource ) && $oSource === self::$last_event_orm_objet){
				if(self::$Main->ActiveDebug && self::$LogLevel>4){
					$ErrLoop = new xErreur;
					$ErrLoop->TxErreur = "Impossible d'executer l'évènement... risque de boucle infinit.";
					$ErrLoop->Source = $Arguments ;
					$ErrLoop->Autres = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,3) ;
					self::$Log->AddToLog(json_encode($ErrLoop));
				}				
				return null;
			}
		}

		$EventArg = new xEventArg($ClassName, $EventType, $oOrm, null, $Param);

		foreach (self::$ListeModuleObserv as $ModObserveur){
			
			foreach ($ModObserveur->ListeObservable as $Observable){
				//self::$Log->Write("Event Recherche: ".$ClassName.' : '.json_encode($Param) ) ;				
				if ($EventType==$Observable){	
					//self::$Log->Write("Event Exection: ".$ClassName.' : '.json_encode($Param).' : '.$nArg[$NbArg-1]) ;
					if(is_array($Param)	){
						self::$running_event_loop = true;
						self::$last_event_orm_objet = $oSource;
						$Retour=$ModObserveur->Raise($EventArg);
						self::$running_event_loop = false;
						self::$last_event_orm_objet = null;
						if(isset($Retour)){
							if ($Retour instanceof xEventArg){
								if ($Retour->StopPropagation){
									if($ModObserveur->Main->ActiveDebug){
										if(self::$Main->ActiveDebug && self::$LogLevel>2){
											self::$Log->Write("Event Propagation Stoppé: ".$EventType.' (Raison: '.$Retour->RaisonStopPropagation.') : '.json_encode($Param) ) ;
										}
										break;
									}
								}
							}
						}
					}else{
						self::$running_event_loop = true;
						self::$last_event_orm_objet = $oSource;
						$ModObserveur->RaiseEvent($ClassName,$Param,$nArg[$NbArg-1]) ;
						self::$running_event_loop = false;
						self::$last_event_orm_objet = null;
					}
				}
			}
		}
		self::$running_event_loop = false;
		self::$last_event_orm_objet = null;
	}

	public static function RaiseEventWithResponse(string $ClassName, mixed $Arguments=null):?xEventReponse{

		if (!is_array($Arguments)){
			self::$Log->AddToLog("WARN: Argument Incompatible dans ".__FUNCTION__.". Tableau attendu mais ".gettype($Arguments) . " fournit ici ". json_encode(debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT,2)) );
		}

		$EventType=null;
		$oSource=null ;
		$nArg=$Arguments ;
		$Param=[] ;
		$NbArg=1 ;		
		
		if (is_array($Arguments)){
			$NbArg=count($Arguments) ;
			
			if ($NbArg){
				$EventType=$Arguments[0];
				//var_dump($EventType);
				for ($i=0; $i < $NbArg ; $i++) {
					$Param[$i]=$Arguments[$i];
				}
				if(isset($Param[2]) && is_object($Param[2]) ){
					$oSource=$Param[2] ;
				}
			}
		}else{
			$EventType=$Arguments ;
			$Param[0]=$EventType ;
		}
		$TEvent=explode('\\',$EventType);
		$nb=count($TEvent) ;

		if(self::$Main->ActiveDebug && self::$LogLevel>4){
			//self::$Log->AddToLog("Recherche d'evenement ORM ".$EventType." ...");
		}
		
		if ($nb>0){
			$nb =$nb-1 ;
			$EventType=$TEvent[$nb];
			$Param[0]=$EventType ;
		}
		
		if(self::$running_event_loop && isset(self::$last_event_orm_objet)){
			if(isset($oSource ) && $oSource === self::$last_event_orm_objet){
				if(self::$Main->ActiveDebug && self::$LogLevel>4){
					$ErrLoop = new xErreur;
					$ErrLoop->TxErreur = "Impossible d'executer l'évènement... risque de boucle infinit.";
					$ErrLoop->Source = $Arguments ;
					$ErrLoop->Autres = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,3) ;
					self::$Log->AddToLog(json_encode($ErrLoop));
				}
				return null;
			}
		}
		
		$EventArg = new xEventArg($ClassName, $EventType, $oSource, null, $Param);
		
		foreach (self::$ListeModuleObserv as $ModObserveur){
			$CanDo = $ModObserveur->CanBeRaised($EventType);
			if ($CanDo){
				foreach ($ModObserveur->ListeObservable as $Observable){
					if ($EventType==$Observable){	
						
						if(is_array($Param)	){
							if($ModObserveur->Main->ActiveDebug){
								if(self::$LogLevel>2){
									$ModObserveur->Main::$Log->AddToLog("Evenement déclenché: ".$EventType." Handler = ".$ModObserveur->Nom." [Param: ".json_encode($Param)." ]");
								}
							}
							self::$running_event_loop = true;
							self::$last_event_orm_objet = $oSource ;
							$Retour=$ModObserveur->Raise($EventArg);
							self::$running_event_loop = false;
							self::$last_event_orm_objet = null ;
							if(isset($Retour)){
								if ($Retour instanceof xEventReponse){
									if($ModObserveur->Main->ActiveDebug){
										if(self::$LogLevel>2){
											$ModObserveur->Main::$Log->AddToLog("Reponse Evenement: ".$EventType." Handler = ".$ModObserveur->Nom." : ".json_encode($Retour)." ");
										}
									}
									if ($Retour->StopPropagation){
										self::$LastEventError[] = $Retour ;
										return $Retour ;
										break;
									}else{
										self::$LastEventSuccess[] = $Retour ;
									}
								}
							}
						}else{
							self::$running_event_loop = true;
							self::$last_event_orm_objet = $oSource ;
							$ModObserveur->RaiseEvent($ClassName,$Param,$nArg[$NbArg-1]) ;
							self::$running_event_loop = false;
							self::$last_event_orm_objet = null ;
						}
					}
				}
			}
		}
		self::$running_event_loop = false;
		self::$last_event_orm_objet = null ;
		return null;
	}

	/**
	 * Indique si un fichier est un dossier ou pas.
	 * La fonctionne is_dir de php ne traitre pas normalement le systeme de fichier windows
	 */
	public static function IsDirectory($DirName){
		return is_dir($DirName);
	}

	/* ---------------------------------------------------------------------------- */

	/**
	 *  An example CORS-compliant method.  It will allow any GET, POST, or OPTIONS requests from any
	 *  origin.
	 *
	 *  In a production environment, you probably want to be more restrictive, but this gives you
	 *  the general idea of what is involved.  For the nitty-gritty low-down, read:
	 *
	 *  - https://developer.mozilla.org/en/HTTP_access_control
	 *  - https://fetch.spec.whatwg.org/#http-cors-protocol
	 *
	 */
	function AutorisationCORS() {
		self::AllowCORS();
	}

	/**
	 *  An example CORS-compliant method.  It will allow any GET, POST, or OPTIONS requests from any
	 *  origin.
	 *
	 *  In a production environment, you probably want to be more restrictive, but this gives you
	 *  the general idea of what is involved.  For the nitty-gritty low-down, read:
	 *
	 *  - https://developer.mozilla.org/en/HTTP_access_control
	 *  - https://fetch.spec.whatwg.org/#http-cors-protocol
	 *
	 */
	public static function AllowCORS() {
		if (php_sapi_name() === 'cli'){
			if(xNAbySyGS::getInstance()->ActiveDebug && self::$LogLevel>4){
				self::$Log->AddToLog("Ce script fonctionne en mode CLI");
			}
			return;
		}
		// Allow from any origin
		if (isset($_SERVER['HTTP_ORIGIN'])) {
			// Decide if the origin in $_SERVER['HTTP_ORIGIN'] is one
			// you want to allow, and if so:
			header("Access-Control-Allow-Origin: *");
			//header("Access-Control-Allow-Origin: {$_SERVER['HTTP_ORIGIN']}");
			header('Access-Control-Allow-Credentials: true');
			header('Access-Control-Max-Age: 86400');    // cache for 1 day
			$header="'Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With' ";
			if(self::$CORS_ALLOW_HEADER && count(self::$CORS_ALLOW_HEADER)){
				foreach(self::$CORS_ALLOW_HEADER as $key => $value){
					if($value == 1){
						$header .=", ".$key ;
					}
				}
			}
			header($header);
		}else{
			header("Access-Control-Allow-Origin: *");
			header('Access-Control-Allow-Credentials: true');
			header('Access-Control-Max-Age: 86400');    // cache for 1 day
		}
		
		// Access-Control headers are received during OPTIONS requests
		if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
			
			if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD'])){
					// may also be using PUT, PATCH, HEAD etc
					header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
				}
			
			if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'])){
					header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
					header("Access-Control-Allow-Headers: {$_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS']}");
				}
		
			exit(0);
		}
		
		//echo "You have CORS!";
	}

	/**
	 * Ajoute un champ d'entete dans le Header des requette HTTP pour passer le test CORS
	 */
	public static function AddHeaderToCORS(string $HeaderName):bool{
		if($HeaderName==''){ return false;}
		if(isset(self::$CORS_ALLOW_HEADER[$HeaderName])){
			self::$CORS_ALLOW_HEADER[$HeaderName] = 1;
			return true;
		}
		self::$CORS_ALLOW_HEADER[$HeaderName]=1;
		return true;
	}

	/**
	 * Retire un champ d'entete dans le Header des requette HTTP
	 */
	public static function RemoveHeaderToCORS(string $HeaderName):bool{
		if($HeaderName==''){ return false;}
		if(isset(self::$CORS_ALLOW_HEADER[$HeaderName])){
			unset(self::$CORS_ALLOW_HEADER[$HeaderName]);
			return true;
		}
		return true;
	}

	/**
	 * Vérifie l'authentification de l'utilisateur en cour
	 * @param bool $SendReponse : Si vrai, envoie automatiquement une réponse au client quand la vérification retourne false.
	 * @return bool : Vrai si correctement authentifié
	 */
	public function ValideUser($SendReponse=true):bool{
		$Err=new xErreur;
		if(!isset($this->MaBoutique)){
			$this->ChargeInfos();
		}
		
		if(self::$NO_AUTH){
			if (!isset($this->User)){
				//Definition d'un utilisateur par défaut en mode NO_AUTH
				$this->User=new xUser($this,null,self::GLOBAL_AUTO_CREATE_DBTABLE) ;
				$this->User->Login=self::NO_AUTH_USER;
				$this->User->Password="" ;
				$this->User->NiveauAcces=1 ;
			}
			return true ;
		}
		if (!isset($this->User) || $this->User->Id==0){
			//self::$Log->Write("Laissez moi vérifier a nouveau l'utilisateur en cour ...");
			self::ReadHttpAuthRequest();
		}
		if (!isset($this->User)){
			self::ReadHttpAuthRequest();
			if ($SendReponse==true){
				$Err->TxErreur='Vous n\'etes pas authentifié !' ;
				$Err->Source= __FUNCTION__ ;
				$reponse=json_encode($Err) ;
				echo $reponse ;				
			}
			return false ;	
		}
		if ($this->User->Id==0){
			//echo "Variable Actuelle: ".$_REQUEST['Token']."</br>" ;
			self::ReadHttpAuthRequest();
			if ($SendReponse==true){
				$Err->TxErreur='Id User introuvable. Vous n\'etes pas authentifié !' ;
				$Err->Source= __FUNCTION__ ;
				$reponse=json_encode($Err) ;
				echo $reponse ;				
			}
			return false ;	
		}
		if ($this->User->Id==0){
			if ($SendReponse==true){
				$traces = debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT,2);
				foreach ($traces as $trace) {
					//echo json_encode($trace);
					self::$Log->Write('Erreur Authentification: Fichier: '.$trace['file'].' Ligne: '.$trace['line'].' Fonction: '.$trace['function']) ;
					//echo '<br>Fichier: '.$trace['file'].' Ligne: '.$trace['line'].' Fonction: '.$trace['function'].'</br>' ;
				}
				//var_dump(debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT,3));
				$Err->TxErreur='Vous n\'etes pas authentifié !' ;
				$Err->Source= __FUNCTION__ ;
				$reponse=json_encode($Err) ;
				echo $reponse ;				
			}
			return false ;
		}
		return true;
	}

	/**
	 * Indique si le framework est chargé depuis une CLI PHP ou Non
	 * @return bool 
	 */
	public static function isRunFromCLI():bool{
		if (php_sapi_name() !== 'cli'){
			return false;
		}
		return true;
	}

	/**
	 * Retourne la dernière erreur liée à un appel aux fonctions JSON_ENCODE ou DECODE
	 */
	function GetJsonError(){
		$TxErreur=null;
		switch (json_last_error()) {
			case JSON_ERROR_NONE:
				$TxErreur=' - No errors';
			break;
			case JSON_ERROR_DEPTH:
				$TxErreur=' - Maximum stack depth exceeded';
			break;
			case JSON_ERROR_STATE_MISMATCH:
				$TxErreur=' - Underflow or the modes mismatch';
			break;
			case JSON_ERROR_CTRL_CHAR:
				$TxErreur=' - Unexpected control character found';
			break;
			case JSON_ERROR_SYNTAX:
				$TxErreur=' - Syntax error, malformed JSON';
			break;
			case JSON_ERROR_UTF8:
				$TxErreur=' - Malformed UTF-8 characters, possibly incorrectly encoded';
			break;
			default:
				$TxErreur=' - Unknown error';
			break;
		}
		if (isset($TxErreur)){
			return $TxErreur ;
		}
		return null;
	}

	/**
	 * Permet l'ajout d'un module de réduction tel que les Bon d'Achat
	 * qui seront appelés a chaque opération de facturation.
	 * @param object $ModuleInstance : Instance du module
	 */
	public function RegisterBonAchatManager(IBonAchatManager $ModuleInstance):bool{
		//var_dump($ModuleInstance);
		if ($ModuleInstance instanceof IBonAchatManager){
			self::$ListeModuleBonAchat[]=$ModuleInstance ;
			return true;
		}
		return false;
	}

	public function PresenceBonAchatModule(string $HandleNomModule):bool {		
		foreach (self::$ListeModuleBonAchat as $ModBonAchat){
			if ($ModBonAchat instanceof IBonAchatManager){
				if (isset($ModBonAchat)){
					if ( strtolower($ModBonAchat->HandleModuleName()) == strtolower($HandleNomModule)){
						return true;
					}
				}
			}
		}
		//$BonAch=new xBonAchatManager($this);

		if ($HandleNomModule !==''){
			try{
				$ModCtl="NAbySy\Lib\BonAchat\\".$HandleNomModule;
				$ModB=new $ModCtl($this);
				if ($ModB instanceof IBonAchatManager){
					return true;
				}
			}catch(Exception $ex){

			}
		}
		return false;
	}

	/**
	 * Retourne le module de paiement correspondant au nom du Handle
	 * ou nul si le module est introuvable
	 */
	public function GetModulePaie(string $HandleNomModule):?IModulePaieManager{
		if (count(self::$ListeModulePaiement)>0){
			foreach(self::$ListeModulePaiement as $Mod){
				//var_dump(get_class($Mod));
				try{
					if ($Mod instanceof IModulePaieManager){
						if ($Mod->HandleModuleName() == $HandleNomModule){
							return $Mod;
							break;
						}
					}
				}
				catch (Exception $ex){

				}
			}
		}
		return null ;
	}

	/**
	 * Convertir si diponible les datas recus par la méthode Post dans le corp du document HTTP
	 * @param bool $MAJ_AUTO_REQUETTE | Si Vrai, met à jour le tableau $_REQUEST automatiquement
	 * @return null|array 
	 */
	public static function ConvertBodyPostToArray($MAJ_AUTO_REQUETTE=true):?array{
		$sortie=null;
		if(count($_GET)>0){
			//self::$Log->AddToLog("Des données GET ont été trouvées: ".json_encode($_GET));
			foreach ($_GET as $key => $value) {
				$CanAdd=true;
				foreach ($_REQUEST as $pkey => $pvalue) {
					if($pkey == $key){
						$CanAdd=false;
						break;
					}
				}
				if($CanAdd){
					$_REQUEST[$key]=$value;
				}
			}
		}
		if(count($_POST)>0){
			//self::$Log->AddToLog("Des données POST_FORM ont été trouvées: ".json_encode($_POST));
			foreach ($_POST as $key => $value) {
				$CanAdd=true;
				foreach ($_REQUEST as $pkey => $pvalue) {
					if($pkey == $key){
						$CanAdd=false;
						break;
					}
				}
				if($CanAdd){
					$_REQUEST[$key]=$value;
				}
			}
		}
		$LISTE_VARIABLE=$_REQUEST;

		$corps=file_get_contents('php://input');
		self::$LastHttpBodyContent = $corps ;

		if (isset($corps)){
			if ($corps !==""){
				// self::$Log->Write("POST DATA Brute: ".$corps);
				// self::$Log->Write("<---------------------------------------------------->");
				$sortie = html_entity_decode($corps);
				// self::$Log->Write("POST DATA Après html_entity_decode: ".$sortie);
				// self::$Log->Write("<---------------------------------------------------->");
				/* $sortie = urldecode($sortie);
				self::$Log->Write("POST DATA Après urldecode: ".$sortie);
				self::$Log->Write("<---------------------------------------------------->"); */
				
			}
		}

		if(isset($sortie)){
			if (trim($sortie)!==""){
				$contenue = $sortie;
				$ContentIsObjet=false;
				// On tente de décoder en tant qu'objet
				$objetDecoded = json_decode($corps);
				// json_last_error() permet de vérifier si une erreur de syntaxe est survenue
				if (json_last_error() === JSON_ERROR_NONE && is_object($objetDecoded)) {
					//Donnée est un Objet JSON
					$ContentIsObjet=true;
					self::$LastJsonObjectInBody = $objetDecoded ;
				}
				if($ContentIsObjet){
					self::$LastJsonObjectInBody = $objetDecoded ;
				}else{
					$lignePar=explode("&",$contenue);
					if (is_array($lignePar)){
						$tableau=[];
						foreach($lignePar as $lignedata){
							$data=explode("=",$lignedata);
							if (is_array($data)){
								if ($data[0] !==""){
									if(isset($tableau[$data[0]])){
										$tableau[$data[0]] = $data[1];
									}
								}
							}
						}
						if (is_array($tableau) && count($tableau)){
							$sortie=$tableau ;
						}
					}
					$postData=$sortie;
					if($postData  && is_array($postData)){
						if(count($postData)){
							//self::$Log->AddToLog("Des données POST ont été trouvées: ".json_encode($postData));
							if(count($_REQUEST)>0){
								foreach ($postData as $key => $value) {
									$CanAdd=true;
									foreach ($_REQUEST as $pkey => $pvalue) {
										if($pkey == $key){
											$CanAdd=false;
											break;
										}
									}
									if($CanAdd){
										$_REQUEST[$key]=$value;
									}
								}
							}else{
								$_REQUEST = $postData;
							}
						}
					}
				}
				
			}
		}
		$LISTE_VARIABLE=$_REQUEST;
		if($LISTE_VARIABLE){
			if(count($LISTE_VARIABLE)){
				$actual_link = (empty($_SERVER['HTTPS']) ? 'http' : 'https') . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
				//self::$Log->AddToLog("Requette Recus ".$actual_link.": Variable de Requette = ".json_encode($LISTE_VARIABLE));
			}
		}
		return $LISTE_VARIABLE;
	}

	public function MAJ_DB(){
		$MySQL=new xDB($this) ;
		$MySQL->DebugMode=false ;
		
		return true ;
	}		

	public function __debugInfo() {
		$NbRoute=0;
		if(isset(self::$UrlRouter)){
			$NbRoute=self::$UrlRouter->count();
		}
        return array(
			'Serveur' => $this->db_serveur,
			'DBUser' => $this->db_user,
			'DBPwd' => '******',
			'DB' =>  $this->DataBase,
			'MasterDB' => $this->MainDataBase,
			'Port' => $this->db_port,
            'InfoClient' => $this->MODULE,
			'URLRoute' => $NbRoute,
        );
    }

	/**
	 * Démarre l'application NAbySyGS et charge tous les modules de gestion.
	 * @param xStartUpInfo $StartInfo : Informations rélative au démarrage du programme
	 * @return ?xNAbySyGS : Instance de l'application NAbySyGS 
	 */
	public static function Start(xStartUpInfo $StartInfo):?xNAbySyGS{
		if (PHP_SAPI !== 'cli' && session_status() == PHP_SESSION_NONE) {
			session_start();
		}
		if(self::$ListeModuleWithHook && count(self::$ListeModuleWithHook)>0){
			foreach (self::$ListeModuleWithHook as $Mod) {
				if($Mod->canRaise()){
					$Mod->onBeforeConnect($StartInfo);
				}
			}
		}

		if (!isset($StartInfo)){
			throw new Exception("Error: NAbySyGS StartInfo is required.", ERR_STARTUP_INFO_MISSING);
			return null ;
		}
		if (!isset($StartInfo->InfoClientMCP)){
			throw new Exception("Error: NAbySyGS MCP Custumer information is required.", ERR_STARTUP_INFO_MISSING);
			return null ;
		}
		if (!isset($StartInfo->Connexion)){
			throw new Exception("Error: NAbySyGSServer information is required.", ERR_STARTUP_INFO_CONN_MISSING);
			return null ;
		}
		if (trim($StartInfo->Connexion->Serveur) =="" ){
			throw new Exception("Error: NAbySyGSServer address is required.", ERR_STARTUP_INFO_CONN_MISSING);
			return null ;
		}

		$Conn = $StartInfo->Connexion ;

		self::$LogLevel = $StartInfo->LogLevel ;
		$nabysy = new xNAbySyGS($Conn->Serveur,$Conn->DBUser,$Conn->DBPwd,$StartInfo->InfoClientMCP,$Conn->DB,$Conn->MasterDB, $Conn->Port, self::$BASEDIR, $StartInfo->DesableTokenAuth)  ;
		if ($nabysy == false){
			$Err=new xErreur();
			$Err->OK=0;
			$Err->TxErreur = "Le module ".$StartInfo->InfoClientMCP->Nom." a rencontré une erreur.";
			echo json_encode($Err) ;
			return null ;
		}
		$nabysy->MODULE->Actif=true;
		$nabysy->ActiveDebug= boolval ($StartInfo->DebugMode) ;
		if($StartInfo->LogLevel>4){
			$nabysy->ActiveDebug=true ;
		}
		self::$LogLevel = $StartInfo->LogLevel ;

		ini_set('display_errors', 0);
		ini_set('display_startup_errors', 0);
		error_reporting(E_ERROR);
		if($nabysy->ActiveDebug){
			ini_set('display_errors', $StartInfo->DisplayErrors);
			ini_set('display_startup_errors', $StartInfo->DisplayStartUpErrors);
			error_reporting($StartInfo->ErrorReporting);
		}

		//On va déclencher les Hook

		$nabysy->ChargeInfos();
		$nabysy->AutorisationCORS();

		if(self::$ListeModuleWithHook && count(self::$ListeModuleWithHook)>0){
			foreach (self::$ListeModuleWithHook as $Mod) {
				if($Mod->canRaise()){
					$Mod->onAfterConnect($StartInfo);
				}
			}
		}

		return $nabysy ;
	}

	/**
	 * Démarre une nouvelle instance de NAbySyGS avec les informations de connexion
	 * @param string $AppName | Nom de l'application utilisans NAbySyGS
	 * @param string $NomClient | Nom du client
	 * @param string $AdresseClient | Adresse du client
	 * @param string $TelClt | Téléphone du client
	 * @param string $Database | Nom de la base de données
	 * @param string $MasterDataBase | Nom de la base de données globale/centrale utilisée par NAbySyGS
	 * @param string $Server | Adresse du serveur de base de donnée. Par défaut: 127.0.0.1
	 * @param string $DBUser | Utilisateur de la base de donnée
	 * @param string $DBPwd | Mot de passe de la base de donnée
	 * @param int $DBPort | Numero du port de la base de donnée. Par défaut le port mysql/mariadb 3306
	 * @return xNAbySyGS 
	 * @throws Exception 
	 */
	public static function Init(string $AppName="NAbySyGS-PAM Internal Service API", string $NomClient="Paul & Aïcha Machinerie SARL",
		string $AdresseClient="Dakar Zack Mbao", string $TelClt="+221 33 836 14 77", string $Database="nabysygs", 
		string $MasterDataBase="nabysygs", string $Server="127.0.0.1", string $DBUser="root", string $DBPwd="", int $DBPort=3306,
		?string $baseDir = null, ?bool $DesableTokenAuth=true, ?bool $InitialSetup=false):xNAbySyGS{
		
		self::ChargeAuthJWTKey();
		self::ChargeOptionsHote();

		if(isset($baseDir)){
			if( $baseDir !==''){
				self::$BASEDIR = $baseDir ;
			}
		}
		self::$IsFirstSetup=$InitialSetup ?? false;
		$InfoClientMCP = new ModuleMCP();
		$InfoClientMCP->Nom = $AppName ;
		$InfoClientMCP->MCP_CLIENT = $NomClient;
		$InfoClientMCP->MCP_ADRESSECLT=$AdresseClient ;
		$InfoClientMCP->MCP_TELCLT= $TelClt ;
		
		$Connexion=new xConnexionInfo();
		$Connexion->DB=$Database;
		$Connexion->MasterDB = $MasterDataBase;
		$Connexion->Serveur = $Server;
		$Connexion->DBUser= $DBUser;
		$Connexion->DBPwd= $DBPwd;
		$Connexion->Port= $DBPort;

		$StartInfo = new xStartUpInfo($InfoClientMCP, $Connexion);
		$StartInfo->DesableTokenAuth = $DesableTokenAuth ;
		$StartInfo->LogLevel = 6 ;
		$StartInfo->DebugMode = true ; //Pour le démarrage en mode debug, à changer selon les besoins
		self::$LogLevel = 6;

		return self::Start($StartInfo);
		
	}

	public static function SetShowDebug(bool $ShowDebug=true, int $DebugLevel=1){
		if($ShowDebug){
			self::$LogLevel = $DebugLevel ;
			ini_set('display_errors', $DebugLevel);
			ini_set('display_startup_errors', $DebugLevel);
			error_reporting(E_ALL);
		}else{
			ini_set('display_errors', 0);
			ini_set('display_startup_errors', 0);
			error_reporting(E_ERROR);
		}
	}

	/**
	 * Indique au module d'authentification NAbySyGS Auth de retourner ou non la réponse d'authentification directement au client
	 * @param bool $SendReponse 
	 * @return void 
	 */
	public static function SetSendAuthReponse(bool $SendReponse=true){
		self::$SendAuthReponse=$SendReponse;
	}

	/**
	 * Définit la clée privée de décodage des token JWT
	 * @param string $Key 
	 * @return bool 
	 */
	public static function SetAuthJWTKey(string $Key):bool{
		if(trim($Key) === ''){
			return false;
		}
		self::$AUTH_JWT_KEY = $Key ;
		return true;
	}

	private static function ChargeAuthJWTKey():void{
		if (defined('__JWT_KEY__') && trim((string)constant('__JWT_KEY__')) !== '') {
			self::$AUTH_JWT_KEY = (string)constant('__JWT_KEY__');
			return;
		}
		$Env = getenv('NABYSY_JWT_KEY');
		if ($Env !== false && trim($Env) !== '') {
			self::$AUTH_JWT_KEY = $Env;
		}
	}

	private static function ChargeOptionsHote():void{
		if (defined('__HOST_ACTIONS_FIRST__')) {
			self::$HOST_ACTIONS_FIRST = (bool)constant('__HOST_ACTIONS_FIRST__');
		} elseif (($EnvOrdre = getenv('NABYSY_HOST_ACTIONS_FIRST')) !== false && $EnvOrdre !== '') {
			self::$HOST_ACTIONS_FIRST = in_array(strtolower($EnvOrdre), ['1', 'true', 'oui', 'yes'], true);
		}
	}

	/**
	 * Définit la durée d'une session utilisateur
	 * @param int $DureeAuth 
	 * @return bool 
	 */
	public static function SetAuthSessionTime(int $DureeAuth = 10800):bool{
		if($DureeAuth<0){
			return false;
		}
		self::$AUTH_DUREE_SESSION = $DureeAuth ;
		return true;
	}

	/**
	 * Retourne la version de NAbySyGS
	 * @return string : Version de NAbySyGS
	 */
	public static function VERSION(){
		return self::getVersion() ;
	}

	/**
	 * Retourne le dossier courant du module où est installé NAbySyGS avec le séparateur à la fin du repertoir
	 * @param bool $HostAppFolder : Si vrai retourne le dossier de travaille de l'application hôte
	 * @return string 
	 */
	public static function CurrentFolder(bool $HostAppFolder=false):string{
		if (xNAbySyGS::isRunFromCLI()) {
			$repSystem = xNAbySyGS::getHostDirectory() ;
			if(!$HostAppFolder){
				$repSystem = xNAbySyGS::getHostDirectory().'vendor'.DIRECTORY_SEPARATOR.'nabysyphpapi'.DIRECTORY_SEPARATOR.'xnabysygs'.DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR ;
			}
			return $repSystem;
		}
		if ($HostAppFolder){
			$Rep = $_SERVER['DOCUMENT_ROOT'] ;
			if(isset(self::$BASEDIR) && self::$BASEDIR !==''){
				$PrecRep = $Rep ;
				$Rep .= DIRECTORY_SEPARATOR.self::$BASEDIR ;
				if(!is_dir(str_replace('/',DIRECTORY_SEPARATOR,$Rep))){
					echo "Creation du dossier ".$Rep." dans ". $PrecRep ." !</br>";
					try {
						mkdir($Rep,0777,true);
					} catch (\Throwable $th) {
							throw $th;
					}
				}
				if(!is_dir(str_replace('/',DIRECTORY_SEPARATOR,$Rep))){
					throw new Exception("Basedir ".$Rep." introuvable !", 1);
				}
				if(self::$GSSubDirectory !== ""){
					$Rep .= DIRECTORY_SEPARATOR.self::$GSSubDirectory ;
					if(!is_dir(str_replace('/',DIRECTORY_SEPARATOR,$Rep))){
						echo "Creation du sous-dossier ".self::$GSSubDirectory." dans ". $PrecRep ." !</br>";
						try {
							mkdir($Rep,0777,true);
						} catch (\Throwable $th) {
								throw $th;
						}
					}
					if(!is_dir(str_replace('/',DIRECTORY_SEPARATOR,$Rep))){
						throw new Exception("GS Sub Directory ".self::$GSSubDirectory." introuvable dans ". $PrecRep ." !", 1);
					}
				}
			}
			$Rep=str_replace('/',DIRECTORY_SEPARATOR,$Rep)  ;
		}else{
			$Rep=dirname(__FILE__);
		}
		$Rep=str_replace('\\',DIRECTORY_SEPARATOR,$Rep) . DIRECTORY_SEPARATOR ;
		return $Rep ;
	}

	/**
	 * Retourne le dossier contenant les catégories des modules de NAbySyGS sans le séparateur de dossier à la fin
	 */
	public static function ModuleGSFolder():string{
		$rep=self::CurrentFolder().'gs' ;
		if(self::NbSubFoldersInFolder($rep) == 0){
			self::$IsFirstSetup = true;
		}
		return $rep ;
	}

	/**
	 * Retourne le dossier contenant les catégories des modules de NAbySyGS personnalisés de l'application hôte sans le séparateur de dossier à la fin
	 */
	public static function ModuleGSHostFolder():string{
		$rep=self::CurrentFolder(true).'gs' ;
		$nbFile=self::NbSubFoldersInFolder($rep) ;
		if($nbFile == 0){
			self::$IsFirstSetup = true;
			self::$Log->AddToLog("ModuleGSHostFolder: ". $rep ." : ".(self::$IsFirstSetup ? "First Setup":"Not First Setup") );
		}
		
		return $rep ;
	}

	/**
	 * Permet de désactiver l'appel double de la CLI pour tenter la synchronistation de la base de donnée
	 * et la structure du projet utilisateur
	 * @return bool 
	 */
	public static function TurnOffIsFirstSetup(): bool {
		$FolderPath = self::ModuleGSHostFolder();
		if (!is_dir($FolderPath)){return false ;} ;
				
		$FolderPath = rtrim($FolderPath, DIRECTORY_SEPARATOR . '/');
		$items      = scandir($FolderPath);
		
		$nbFile = count(array_filter(
			$items,
			fn($f) => $f !== '.' && $f !== '..' && is_dir($FolderPath . DIRECTORY_SEPARATOR . $f)
		));
		if($nbFile == 0){
			//On créér un dossier vierge pour indiquer que le setup a été effectué au moins une fois
			$dummyFolder = $FolderPath . DIRECTORY_SEPARATOR . "setup_done";
			if(!is_dir($dummyFolder)){
				try {
					self::$Log->AddToLog("TurnOffIsFirstSetup: Désactivation du Setup via la création du dossier ". $dummyFolder);
					mkdir($dummyFolder, 0777, true);	
				} catch (\Throwable $th) {
					//throw $th;
				}
			}
		}
		return true;
	}

	/**
	 * Retourne le nombre de fichier dans un dossier
	 * @param string $FolderPath 
	 * @return int 
	 */
	public static function NbSubFoldersInFolder(string $FolderPath): int {
		if (!is_dir($FolderPath)) return 0;
		
		$FolderPath = rtrim($FolderPath, DIRECTORY_SEPARATOR . '/');
		$items      = scandir($FolderPath);
		
		return count(array_filter(
			$items,
			fn($f) => $f !== '.' && $f !== '..' && is_dir($FolderPath . DIRECTORY_SEPARATOR . $f)
		));
	}


	/**
	 * Retourne un objet Liste typée.
	 * @param mixed $Objet : Le typage accepté par la liste
	 * @return xNAbySyCustomListOf 
	 */
	public static function ListOf(...$constructorArgs):xNAbySyCustomListOf{
		$Objet = $constructorArgs[0];
		return xNAbySyCustomListOf::GetListOf($Objet, $constructorArgs);
	}

	/**
	 * Retourne l'Objet principal NAbySyGS
	 * @return xNAbySyGS 
	 */
	public static function getInstance(?xBoutique $Boutique=null, bool $IgnoreTechnoWeb=false):xNAbySyGS{
		$nab=self::$Main;
		if(!$IgnoreTechnoWeb && !isset($Boutique)){
			try {
				if(isset($nab::$TechnoWEBMgr)){
					//self::$Log->Write("Je suis ici ".__CLASS__);
					if($nab::$TechnoWEBMgr->Ready()){
						//self::$Main->LoadDataBaseFromTechnoWEBClient(true); ;
					}
				}
			} catch (\Throwable $th) {
				self::$Log->Write($th->getMessage());
			}
		}
		
		if(isset($Boutique)){
			if($Boutique->Id>0){
				$nab->SelectBoutique($Boutique->Id);
			}
		}
		return $nab;
	}

	/**
	 * Permet de personnaliser les champs de la base de donnée à partir d'un fichier de configuration JSON
	 */
	public  static function LoadConfigFile(string $FichierConfig = "",bool $forceArray=true, bool $createIfNotExist=true){
		if($FichierConfig==''){
			$FichierConfig = self::$Main->CurrentFolder(true) . "appconfig.json" ;
		}
        if (!file_exists($FichierConfig)){
			if (!$createIfNotExist){
				return false ;
			}
			$ParamDefaut['APP']=self::$Main->MODULE->Nom;
			$ParamDefaut['APP_VERSION']=self::$Main->MODULE->Version;
			if (!self::SaveConfigToFile($FichierConfig, $ParamDefaut)){
				return false;
			}
        }
        //On récupere la configuration
        $string = file_get_contents($FichierConfig);
		if ($string==""){
			$ParamDefaut['APP']=self::$Main->MODULE->Nom;
			$ParamDefaut['APP_VERSION']=self::$Main->MODULE->Version;
			if (!self::SaveConfigToFile($FichierConfig, $ParamDefaut)){
				return false;
			}
			$string = file_get_contents($FichierConfig);
		}
		try{
			$MyParametre = json_decode($string,$forceArray);
		}catch(Exception $ex){
			$TxMsg[] = "JSON ERROR: " . json_last_error();
			$TxMsg[] = $ex->getMessage();
			self::$Main->AddToJournal(__CLASS__.'.SaveConfigToFile', 0, "", "ERR: L".__LINE__.": ".json_encode($TxMsg));
			return false;
		}
        if (isset($MyParametre)){
            if (is_array($MyParametre) || is_object($MyParametre)){
                return $MyParametre;
            }
        }
		return false;
    }

	public static function SaveConfigToFile(string $FichierConfig='' ,array | object $Config=null):bool{
		if(trim($FichierConfig)==""){
			$FichierConfig = self::$Main->CurrentFolder(true). "appconfig.json" ;
		}
		$JsonFormat = "{}";
		if (trim($FichierConfig) ==''){
			return false;
		}
		try{
			if (is_object($Config)){
				$JsonFormat = json_encode($Config, JSON_FORCE_OBJECT);
			}
			if (is_array($Config)){
				$JsonFormat = json_encode($Config);
			}
		}catch(Exception $ex){
			$TxMsg[] = "JSON ERROR: " . json_last_error();
			$TxMsg[] = $ex->getMessage();
			self::$Main->AddToJournal(__CLASS__.'.SaveConfigToFile', 0, "", "ERR: L".__LINE__.": ".json_encode($TxMsg));
			return false;
		}
		try {
			// Extraire le chemin du répertoire à partir du chemin du fichier
			$repertoire = dirname($FichierConfig);
			// Vérifier si le répertoire existe, sinon le créer
			if (!is_dir($repertoire)) {
				if (!mkdir($repertoire, 0777, true)) {
					die("Erreur : Impossible de créer le répertoire $repertoire.\n");
				}
			}
		} catch (\Throwable $th) {
			self::$Main->AddToJournal("DEBUG",0,"LOAD ".__FUNCTION__,"Impossible de créer le dossier ". $repertoire);
		}
		try{
			//echo "Ecriture dans le fichier ". realpath($FichierConfig)."</br>" ;
			self::$Main->AddToJournal("DEBUG",0,"LOAD ".__FUNCTION__,"Ecriture dans ".realpath($FichierConfig));
			$file = fopen($FichierConfig,'w');
			if ($file){
				fwrite($file, $JsonFormat);
				fclose($file);
			}else{
				echo "Erreur d'écriture dans le fichier ". realpath($FichierConfig)."</br>" ;
				echo "ERREUR SYSTEME DE FICHIER: Impossible d'ecrire dans le fichier: ".realpath($FichierConfig)."</br>Debug Trace: ";
				echo json_encode(debug_backtrace());
				return false;
				//exit;
			}
			
		}catch(Exception $ex){
			$TxMsg[] = $ex->getMessage();
			self::$Main->AddToJournal(__CLASS__.'.SaveConfigToFile', 0, "", "ERR: L".__LINE__.": ".json_encode($TxMsg));
			return false;
		}
		return true;
		
	}

	/**
	 * Vérifie qu'une connexion MySQLi est fermée ou non
	 * @param mysqli $link 
	 * @return bool 
	 */
	public static function IsDBlinkClosed(mysqli $link):bool{
		try {
				$link->ping()  ;
				return true;
			} catch (\Throwable $th) {
				//throw $th;
			}
		return false;
	}

	public function LoadDataBaseFromTechnoWEBClient(?bool $CreateDynamicBoutique = false):xNotification{
		$BoutiqueCible=null;
		$Notif = new xNotification();
		$Notif->OK=0;
		if(isset($_REQUEST['IDTECHNOWEB'])){
			//Si IdTechnOWeb fournit, on recherche la bonne base de donnée.
			$IdTechnoWeb = trim($_REQUEST['IDTECHNOWEB']);
			
			if($IdTechnoWeb !==''){
				//self::$Log->AddToLog("Recherche de l'ID TechnoWEB ".$IdTechnoWeb);
				$CltTechnoWeb = self::$TechnoWEBMgr::GetClientTechnoWeb($IdTechnoWeb);
				if ($CltTechnoWeb){
					$CltTechnoWeb->Refresh();
					if($CltTechnoWeb->Id){
						self::$TECHNOWEB_ACTIVE=true;
						self::$TechnoWEBClient = $CltTechnoWeb ;
						//self::$Log->AddToLog("TechnoWEB en cour d'utilisation ".self::$TECHNOWEB_ACTIVE ? 'OUI' : 'NON');
						//self::$Log->AddToLog("Client TechnoWEB Trouvé ".$CltTechnoWeb->RaisonSocial." ID=".$CltTechnoWeb->Id);
						$IsDynamicBout=false;
						$CltDataBase=trim($CltTechnoWeb->ServiceDB) ;
						if ($CltDataBase !==''){
							if($CltTechnoWeb->DBExiste($CltDataBase)){
								if(isset($CreateDynamicBoutique) && $CreateDynamicBoutique){
									//On va générer une Boutique sans l'enregistrer dans la base de donnée master
									if($this->ActiveDebug && self::$LogLevel>2){
										self::$Log->AddToLog(" Creation dynamique d'une Boutique pour ".$CltTechnoWeb->RaisonSocial." ...");
									}
									$IdB=null;
									if($CltTechnoWeb->ServiceDBPort==''){
										$CltTechnoWeb->ServiceDBPort = 3306;
										$CltTechnoWeb->Enregistrer();
									}
									if($CltTechnoWeb->ServiceDBUser==''){
										$CltTechnoWeb->ServiceDBUser = "pharmcp";
										$CltTechnoWeb->Enregistrer();
									}
									if($CltTechnoWeb->ServiceDBPwd==''){
										$CltTechnoWeb->ServiceDBPwd = "microcp";
										$CltTechnoWeb->Enregistrer();
									}
									
									xORMHelper::$UseMasterLinkOnNextInit=true;
									$Bout = new xORMHelper($this,$IdB,self::GLOBAL_AUTO_CREATE_DBTABLE,"boutique",$CltTechnoWeb->DataBase);
									$Bout->DBName = $CltDataBase ;
									$Bout->Nom = $CltTechnoWeb->RaisonSocial ;
									$Bout->DBase = $CltDataBase ;
									$Bout->DBName = $CltDataBase ;
									$Bout->Serveur = $CltTechnoWeb->AdresseIP_VPN ;
									$Bout->DBPort = (int)$CltTechnoWeb->ServiceDBPort ;
									$Bout->DBUser = $CltTechnoWeb->ServiceDBUser;
									$Bout->DBPassword = $CltTechnoWeb->ServiceDBPwd;

									$IsDynamicBout=true;
									$BoutiqueCible = new xBoutique($Bout->Main,0,false,$Bout->Table, $CltTechnoWeb->DataBase);

									$BoutiqueCible->DBName = $Bout->DBName ;
									$BoutiqueCible->Nom = $Bout->Nom ;
									$BoutiqueCible->DBase = $Bout->DBase ;
									$BoutiqueCible->Serveur = $Bout->Serveur ;
									$BoutiqueCible->DBPort = (int)$Bout->DBPort ;
									$BoutiqueCible->DBUser = $Bout->DBUser;
									$BoutiqueCible->DBPassword = $Bout->DBPassword ;

									$CanAdd=true;
									if(count($this->Boutiques)){
										foreach ($this->Boutiques as $BoutX) {
											if($Bout->Nom == $BoutX->Nom && $Bout->Serveur == $BoutX->Serveur ){
												$CanAdd=false;
												break;
											}
										}
									}
									if($CanAdd){
										$this->Boutiques[]=$BoutiqueCible ;
									}
									
									$CanAdd=true;
									if(count(self::$ListeBoutique)){
										foreach (self::$ListeBoutique as $BoutX) {
											if($Bout->Nom == $BoutX->Nom && $Bout->Serveur == $BoutX->Serveur){
												$CanAdd=false;
												break;
											}
										}
									}
									if($CanAdd){
										self::$ListeBoutique[]=$BoutiqueCible ;
									}
								}else{
									$BoutiqueCible = self::GetBoutique(-1,$CltTechnoWeb->RaisonSocial, $CltDataBase) ;
									if(!isset($BoutiqueCible)){
										self::$Log->Write(__FILE__." LIGNE: ".__LINE__ . ": Client ".$CltTechnoWeb->RaisonSocial." introuvable !");
										$IdB=null;
										self::$Log->Write(__FILE__." LIGNE: ".__LINE__. ": Création de la boutique pour: ". $CltTechnoWeb->RaisonSocial . " BD Existant: ".$CltDataBase." | MainDatabase: ".$this->MainDataBase) ;

										$Bout = new xORMHelper($this,$IdB,self::GLOBAL_AUTO_CREATE_DBTABLE,"boutique",$this->MainDataBase);
										$Bout->DBName = $CltDataBase ;
										$Bout->Nom = $CltTechnoWeb->RaisonSocial ;
										$Bout->DBase = $CltDataBase ;
										$Bout->Serveur = $this->MaBoutique->Serveur ;
										$Bout->DBUser = "pharmcp";
										$Bout->DBPassword = "microcp";
										
										if($Bout->Enregistrer()){
											$BoutiqueCible =  new xBoutique($this, $Bout->Id,false);
											$CanAdd=true;
											if(count($this->Boutiques)){
												foreach ($this->Boutiques as $BoutX) {
													if($Bout->Id == $BoutX->Id){
														$CanAdd=false;
														break;
													}
												}
											}
											if($CanAdd){
												$this->Boutiques[]=$BoutiqueCible ;
											}
											
											$CanAdd=true;
											if(count(self::$ListeBoutique)){
												foreach (self::$ListeBoutique as $BoutX) {
													if($Bout->Id == $BoutX->Id){
														$CanAdd=false;
														break;
													}
												}
											}
											if($CanAdd){
												self::$ListeBoutique[]=$BoutiqueCible ;
											}
										}

									}else{
										//self::$Main::$Log->AddToLog("DB Cible TechnoWEB : ".$BoutiqueCible->ToJSON());
										if($BoutiqueCible->DBName !== $CltDataBase){
											self::$Log->Write(__FILE__." LIGNE: ".__LINE__. ": Mise a jour de la boutique pour: ". $CltTechnoWeb->RaisonSocial . " BD Existant: ".$CltDataBase." | MainDatabase: ".$this->MainDataBase) ;
											$BoutiqueCible->DBName = $CltDataBase ;
											$BoutiqueCible->DBase = $CltDataBase ;
											$BoutiqueCible->Enregistrer() ;
										}
									}

									$BoutiqueCible->DataBase = $BoutiqueCible->DBName ;
									if($BoutiqueCible->DataBase !== $BoutiqueCible->DBName){
										//var_dump($BoutiqueCible->DBName );exit;
										$BoutiqueCible->DBName = $BoutiqueCible->DataBase ;
									}
								}


								if($BoutiqueCible){
									//self::$Log->Write("CltDataBase: ".$CltDataBase." BD=".$BoutiqueCible->DataBase);
									//self::$Log->Write("Boutique précédente: ".$this->MaBoutique->Nom." BD=".$this->MaBoutique->DBName);
									//self::$Log->Write( "Future DataBase: ". $BoutiqueCible->DBName." dafinit dans ".$BoutiqueCible->FullTableName()) ;
									if($BoutiqueCible->DBName ==''){
										//var_dump(__FILE__." LIGNE: ".__LINE__. ": BoutiqueCible->DBname ='' !!!");
										self::$Log->Write(__FILE__." LIGNE: ".__LINE__. ": BoutiqueCible->DBname ='' !!!");
										$BoutiqueCible->DBname = $CltDataBase ;
									}

									$this->MaBoutique = $BoutiqueCible;
									//On ce connnecte via TechnoWEB si Serveur différent de l'adresse IP local
									if($CltTechnoWeb->AdresseIP_VPN !=='' ){
										if($CltTechnoWeb->AdresseIP_VPN !== '127.0.0.1' &&
											$CltTechnoWeb->AdresseIP_VPN !== 'localhost' ){
												if($CltTechnoWeb->ServiceDBUser == ''){
													$CltTechnoWeb->ServiceDBUser="pharmcp";
												}
												if($CltTechnoWeb->ServiceDBPwd == ''){
													$CltTechnoWeb->ServiceDBPwd="microcp";
												}
												if((int)$CltTechnoWeb->ServiceDBPort == 0){
													$CltTechnoWeb->ServiceDBPort=3306;
												}
												$CltTechnoWeb->Enregistrer();
												if($this->ActiveDebug && self::$LogLevel>3){
													self::$Log->AddToLog("Connexion via TechnoWEB ... ");
												}
//												echo __FILE__." L".__LINE__." DBName Avant: " . $BoutiqueCible->DBName."</br>" ;
												$this->restartConnexion($CltTechnoWeb->AdresseIP_VPN, 
													$CltTechnoWeb->ServiceDBUser,
													$CltTechnoWeb->ServiceDBPwd, 
													$this->MODULE,
													trim($CltTechnoWeb->ServiceDB),
													(int)$CltTechnoWeb->ServiceDBPort,
													true
													);
												if($this->ActiveDebug && self::$LogLevel>3){
													self::$Log->AddToLog("Client TechnoWEB connecté: ".$CltTechnoWeb->RaisonSocial." ID=".$CltTechnoWeb->Id);
												}
												//echo __FILE__." L".__LINE__." DBName Après: " . $BoutiqueCible->DBName."</br>" ; 

											}
									}
									/******************************************************************************* */
									//echo __FILE__." L".__LINE__." Database en cour sera ".$Bout->DBName."</br>";exit;
									$this->SelectDB($CltDataBase);
									$this->DataBase = $CltDataBase;
									$this->RepWork = $CltDataBase."-".$CltTechnoWeb->Id;

									if(!is_dir($this->RepWork)){
										try {
											//echo "Création du dossier ".$this->RepWork;
											mkdir($this->RepWork,0777,true);
										} catch (\Throwable $th) {
											self::$Log->Write("Impossible création du dossier ".$this->RepWork . " [ERR] ".$th->getMessage());
											$this->AddToJournal(null,null,"ERREUR",__FILE__. " L".__LINE__." : Erreur: ".$th->getMessage());
											//throw $th;
										}
									//}
									}
									$Dt=date('mY') ;
									self::$Log=new xLog($this,"NAbySyGS_Log-".$Dt.".csv") ;
									//echo __FILE__." Ligne ".__LINE__." Après DataBase= ". $BoutiqueCible->DataBase."</br>" ;
								}
							}else{
								$Err=new xErreur();
								$Err->TxErreur="Base de donnée ".$CltTechnoWeb->ServiceDB." introuvable sur le serveur !";
								$Err->SendAsJSON();
								return $Err ;
							}
							
						}
					}
				}else{
					if(self::$LogLevel>2 && $this->ActiveDebug){
						self::$Log->AddToLog("ID-TechnoWeb ".$IdTechnoWeb." introuvable. ");
					}
					$this->AutorisationCORS();
					$Err=new xErreur();
					$Err->TxErreur="ID-TechnoWeb ".$IdTechnoWeb." est introuvable !";
					$Err->SendAsJSON();
					return $Err ;
				}
			}
		}
		if($BoutiqueCible){
			//self::$Log->Write("IDTechnoWeb: ".$IdTechnoWeb,1) ;
			$this->RefreshParametre($CltDataBase);
			$Notif->Contenue=$BoutiqueCible ;
			$Notif->OK=1 ;
		}else{
			$Notif->OK = 0 ;
			$Notif->TxErreur='Impossible de determiner votre compte TechnoWEB.';
		}
		return $Notif ;
	}

	public static function GetBoutique(?int $IdBout=-1, string $RaisonSocial="", string $CltDataBase=""):xBoutique|null{
		foreach (self::$ListeBoutique as $Bout) {
			if($IdBout == $Bout->Id){
				return $Bout ;
			}
			if(trim($CltDataBase) !==""){
				if(strtolower($Bout->DBName) ==strtolower($CltDataBase) ){
					return $Bout ;
				}
			}
			if(trim($RaisonSocial) !==""){
				if(strtolower($Bout->Nom) ==strtolower($RaisonSocial) ){
					return $Bout ;
				}
			}
		}
		//Si on est ici on va rechercher directement dans la BD
		self::$Log->Write(__FILE__." LIGNE: ".__LINE__ . ": Si on est ici on va rechercher directement dans la BD" );
		$BoutDefaut = self::getInstance()->MaBoutique;
		if ($BoutDefaut){
			$Lst = $BoutDefaut->ChargeListe(" (Nom like '".$RaisonSocial."' OR DBName like '".$CltDataBase."' ) ",null,"ID");
			if($Lst->num_rows){
				$rw=$Lst->fetch_assoc();
				$Bout = new xBoutique($BoutDefaut->MODULE, $rw['ID'],false);
				self::$ListeBoutique[]=$Bout ;
				return $Bout ;
			}else{
				self::$Log->Write(__FILE__." LIGNE: ".__LINE__ . ": Client ".$RaisonSocial." est aussi introuvable dans la boutique principale ".$BoutDefaut->DataBase." !");
			}
		}
		return null;
	}

	/**
	 * Rafraichit les paramètres ou recharge de nouveaux paramètres basés sur une base donnée cliente.
	 * @param string $CltDataBase : Base de donnée.
	 * @return bool 
	 */
	public function RefreshParametre(string $CltDataBase =''):bool{
		if(trim($CltDataBase) !==''){
			if(!self::$TECHNOWEB_ACTIVE){
				$this->Parametre=new xORMHelper($this,1,true,"parametre",$CltDataBase);
			}
			//self::$Log->Write("RAFRAICHISSEMENT DES PARAMETRE: ".$this->Parametre->FullTableName());
		}
		if(!isset($this->Parametre)){
			$this->Parametre=new xORMHelper($this,1,true,"parametre",trim($CltDataBase) != '' ? $CltDataBase : null);
		}

		if ($this->Parametre->Id==0){
			$Lst=$this->Parametre->ChargeListe();
			if ($Lst->num_rows){
				$rw=$Lst->fetch_assoc();
				$this->Parametre=new xORMHelper($this,$rw['ID'],true,"parametre",$CltDataBase);
			}else{
				//Il n'y a aucun parametre on le crée
				$this->Parametre->Monnaie = "F CFA";
				$this->Parametre->MonnaieLong = "FRANCS CFA";
				$Date=date('Y-10-01');
				$Dte=new DateTime($Date);
				$this->Parametre->GARDE_DATE_ACTIVATION = date('Y-01-01 h:i:s');
				$this->Parametre->GARDE_DATE_NOTIFIEE = $this->Parametre->GARDE_DATE_ACTIVATION ;
				$this->Parametre->GARDE_DATE_NOTIFIER_LOCALEMENT = $this->Parametre->GARDE_DATE_ACTIVATION ;
				$this->Parametre->DatePremiereScolarite = $this->Parametre->GARDE_DATE_ACTIVATION ;
				$this->Parametre->Enregistrer();
			}

		}
		return $this->Parametre->Refresh();
	}


	/**
	 * Retourne tous les paramètres passée depuis un appel d'url
	 * @return array 
	 */
	public static function GetHttpRequestParam():array{
		if(isset($GLOBALS['PARAM'])){
			return $GLOBALS['PARAM'] ;
		}
		return [];
	}

	/**
	 * Traite les demandes d'authentifications
	 * @return void 
	 */
	public static function ReadHttpAuthRequest(){
		
		$User=null ;
		//echo __FILE__." L".__LINE__.": Je lance ma lecture ici</br>";
		require 'auth.php';
		//var_dump(self::$Main->User->Login);exit;
		return;
	}

	/**
	 * Lance le traitement des requêttes HTTP par NAbySyGS
	 * @return void 
	 */
	public static function ReadHttpRequest(){
		if(!isset(self::$Main->User)){
			self::$Main->ChargeInfos();
		}
		require 'gs_api.php';
	}

	/**
	 * Permet de passer les routeurs basée sur l'url
	 * @return void 
	 */
	public static function ReadUrlRouterRequest():?xGSUrlRouterResponse{
		if(self::$UrlRouter->count()==0){return null;}
		return self::$UrlRouter::resolveUrlRoute();
	}

	/**
	 * Extrait le namespace d'un fichier PHP de manière robuste.
	 * Supporte la syntaxe ; et la syntaxe avec accolades {}.
	 */
	public static function getNamespaceFromFile(string $filePath): ?string {
		if (!file_exists($filePath)) {
			return null;
		}

		$tokens = token_get_all(file_get_contents($filePath));
		$count = count($tokens);
		$namespace = '';
		$i = 0;

		while ($i < $count) {
			// On cherche le token T_NAMESPACE
			if (is_array($tokens[$i]) && $tokens[$i][0] === T_NAMESPACE) {
				$i++; // On passe au token suivant l'espace
				
				// On continue de lire jusqu'à trouver ';' ou '{'
				while ($i < $count && !in_array($tokens[$i], [';', '{'])) {
					if (is_array($tokens[$i])) {
						// On concatène les noms (T_STRING) et les séparateurs (T_NS_SEPARATOR / T_NAME_QUALIFIED)
						$namespace .= $tokens[$i][1];
					}
					$i++;
				}
				
				return trim($namespace);
			}
			$i++;
		}

		return null;
	}

	/**
	 * Permet de décoder un Token JWT
	 * @param string $JWT_TOKEN 
	 * @param null|string $Key 
	 * @param null|string $Algo 
	 * @param bool $NoRetournError 
	 * @return object|null 
	 */
	public static function DecodeJWToken(string $JWT_TOKEN, ?string $Key=null,?string $Algo='HS256',$NoRetournError=true){
		if(!isset($Key) || $Key === ''){
			$Key = self::$AUTH_JWT_KEY;
		}
        $decoded=null;
        if (isset($JWT_TOKEN)){
            try{
                $decoded = JWT::decode($JWT_TOKEN, $Key, array($Algo));
                //var_dump($decoded);//exit;
                if (!isset($decoded->user_data)){
                    $decoded->user_data=json_decode($decoded->user_data);
                }
            }
            catch (Exception $e){

                if($e->getMessage() == "Expired token"){
                    list($header, $payload, $signature) = explode(".", $JWT_TOKEN);
                    $payload = json_decode(base64_decode($payload));
                    //$refresh_token = $payload->data->refresh_token;
                    //print_r($payload->user_data) ;
                    $Err=new xErreur ;
                    $Err->TxErreur="(ERR:SESSION_EXP) Votre session a expirée" ;
                    $Err->OK=0;
                    $Err->Source="auth.class.php" ;
                    $Err->Extra="Reconnectez-vous svp." ;
                    $Reponse=json_encode($Err) ;
                    //echo $Reponse ;
                    $decoded=$Err ; //"EXPIRE" ;
                    if (!$NoRetournError){
                        if(!xNAbySyGS::isRunFromCLI()){
                            http_response_code(401); 
                        }
                       self::AllowCORS();
                        $Err->SendAsJSON();
                        if(!xNAbySyGS::isRunFromCLI()){
                            exit ;
                        }
                    } 
                
                } else {
                
                    // set response code
                    if(!xNAbySyGS::isRunFromCLI()){
                        http_response_code(401);
                    }
                
                    // show error message
                    self::AllowCORS();
                    $Err=new xErreur ;
                    $Err->TxErreur="Accès refusé" ;
                    $Err->Autres = $e->getMessage();
                    $Err->OK=0;
                    $Err->Source="auth.class.php" ;
                    $Err->SendAsJSON();
                    if(!xNAbySyGS::isRunFromCLI()){
                        die();
                    }
                }
            }
        }
        return $decoded ;
    }

	/**
	 * Retourne ou enregistre l'etat de verroue sur la création des champs dynaminques en base de donnée.
	 * Il est vivement conseillé d'activer se paramètre après le cycle de devollopement.
	 * @param null|bool $Lock Si Vrai allors, aucun nouveau champ sera automatiquement créer dans les modules ORM
	 * @return bool Retourne l'etat en cour du vérroue.
	 */
	public static function LockAutoCreateField(?bool $Lock=null):bool{
		if(isset($Lock)){
			self::$GLOBAL_LOCK_AUTO_CREATE_FIELD = $Lock ;
		}
		return self::$GLOBAL_LOCK_AUTO_CREATE_FIELD ;
	}


	/**
	 * Autocorrection de l'encodage dans une base de donnée.
	 * @param null|string $dbname 
	 * @return void 
	 */
	public static function AutoCorrectDBCharset(?string $dbname=null): void {
		$corrigetout=false;
		if(!isset($dbname)){
			$dbname = self::getInstance()->MasterDataBase;
			$corrigetout=true;
		}
        self::$Log->AddToLog( "🔍 Analyse de la base de données [{$dbname}] en cours...");

        // 1. Détecter les tables ayant des colonnes avec les mauvais encodages
        $tablesToConvert = self::detectProblematicTables($dbname);

        if (empty($tablesToConvert)) {
            self::$Log->AddToLog( "✅ Félicitations ! Aucune table avec du 'latin1_swedish_ci' ou 'utf8_general_ci' n'a été détectée.");
            return;
        }

        self::$Log->AddToLog( "⚠️ " . count($tablesToConvert) . " table(s) contenant des encodages mixtes ou obsolètes trouvée(s) :");
        foreach ($tablesToConvert as $tableName) {
            self::$Log->AddToLog( "   - Table : {$tableName}");
        }

        self::$Log->AddToLog( "\n🚀 Lancement de la conversion automatique vers utf8mb4...");

        // 2. Exécuter la conversion uniquement sur les tables détectées
        foreach ($tablesToConvert as $tableName) {
            self::convertTable($tableName);
        }

        self::$Log->AddToLog( "🎉 Optimisation terminée avec succès pour toutes les tables affectées !");
    }

	/**
     * Détecte les tables qui possèdent au moins une colonne en latin1_swedish_ci ou utf8_general_ci
     */
	public static function detectProblematicTables(string $dbName): array {
        
		$sql = "SELECT DISTINCT TABLE_NAME 
                FROM information_schema.COLUMNS 
                WHERE TABLE_SCHEMA = ? 
                AND COLLATION_NAME IN ('latin1_swedish_ci', 'utf8_general_ci')";

        // Préparation de la requête avec MySQLi
        $stmt = self::$master_db_link->prepare($sql);
        if (!$stmt) {
            throw new Exception("Erreur de préparation : " . self::$master_db_link->error);
        }

        $stmt->bind_param("s", $dbName);
        $stmt->execute();
        
        // Récupération des résultats
        $result = $stmt->get_result();
		$tables = [];
        while ($row = $result->fetch_row()) {
            $tables[] = $row[0]; // Récupère le nom de la table
        }
		$stmt->close();
		return $tables;
    }

	/**
     * Applique l'ALTER TABLE de conversion sur une table spécifique
     */
    public static function convertTable(string $tableName): void {
        try {
			// Protection du nom de la table contre les injections SQL structurelles
			$escapedTable = self::$master_db_link->real_escape_string($tableName);
			$sql = "ALTER TABLE `{$escapedTable}` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";

			if (self::$master_db_link->query($sql) === true) {
				self::$Log->AddToLog( "   ✅ Table `{$tableName}` convertie avec succès.");
			} else {
				self::$Log->AddToLog( "   ❌ Erreur lors de la conversion de la table `{$tableName}` : " . self::$master_db_link->error);
			}
        } catch (Exception $e) {
			self::$Log->AddToLog( "   ❌ Erreur lors de la conversion de la table `{$tableName}` : " . $e->getMessage());
        }
    }

	/**
	 * Retourne le repertoir principal de l'API en Mode CLI ou en mode APache/Php
	 * le slash de la fin est ajouté automatiquement
	 * @return string 
	 */
	public static function getHostDirectory():string{
		if (php_sapi_name() === 'cli') {
			// ── Contexte CLI (Composer post-install) ──
			$host_directory = nabysyFindHostRoot(__DIR__);
			if ($host_directory === null) {
				return __DIR__;
			}
			return $host_directory.DIRECTORY_SEPARATOR ;
		}else{
			return self::CurrentFolder(true);
		}
	}

	/**
	 * Permet la création automatique d'un dossier avec tous les droits pour 
	 * permettre la lecture/écriture en mode CLI/HTTP
	 * @param string $RepWork : Chemin d'accès complet ou relative
	 * @return bool 
	 */
	public static function createFolder(string $RepWork):bool{
        if (!is_dir($RepWork)) {
            // 1. Sauvegarde et modification de l'umask global (0002 donne les droits 775 au dossier)
            $oldumask = umask(0002);

            // 2. Tentative de création du dossier
            // On utilise un bloc try/catch ou une vérification classique
            if (@mkdir($RepWork, 0777, true)) {
                
                // 3. Force le bit SGID (2775) pour l'héritage futur des fichiers et dossiers
                chmod($RepWork, 02775);
                
                // Restauration de l'umask immédiatement après l'opération réussie
                umask($oldumask);
                
                // self::$Main::$Log->Write("Dossier ".$RepWork." créé !");
            } else {
                // Restauration de l'umask en cas d'échec
                umask($oldumask);
                if(xNAbySyGS::isRunFromCLI()){
                    echo "Création Impossible du dossier ".$RepWork.PHP_EOL;
                }else{
					nabysyBootstrapLog("Création Impossible du dossier ".$RepWork);
				}
                xNAbySyGS::$Log->Write("Impossible de créer le dossier ".$RepWork." !");
                return false;
            }
        }
        return true;
    }

	/**
     * S'assure que l'utilisateur en cour en mode CLI est bien dans le groupe apache (www-data)
     * si nous sommes sur des machine Linux/Unix/macOS
     * @return bool 
     * @throws Exception 
     */
    public function verifierGroupeApache():bool {
        if (PHP_OS_FAMILY === 'Windows') {
            return true; 
        }
        if(!self::isRunFromCLI()){
			return true;
		}

        $currentUserInfo = posix_getpwuid(posix_getuid());
		$currentUsername = $currentUserInfo['name'];

		// 2. Détection dynamique du groupe (Apache ou Nginx selon la distribution)
		$webGroupInfo = posix_getgrnam('www-data') 
					?: posix_getgrnam('nginx') 
					?: posix_getgrnam('apache');

		if (!$webGroupInfo) {
			throw new Exception("Erreur de déploiement : Impossible de trouver le groupe système du serveur Web (www-data, nginx ou apache) sur ce serveur.");
		}

		$webGid = $webGroupInfo['gid'];
		$nomGroupeCible = $webGroupInfo['name'];

		// 3. Vérification de l'appartenance
		$userGroupIds = posix_getgroups();

		if (!in_array($webGid, $userGroupIds)) {
			$message = PHP_EOL . "=====================================================================" . PHP_EOL;
			$message .= "❌ ERREUR DE CONFIGURATION SYSTÈME SÉCURITÉ" . PHP_EOL;
			$message .= "=====================================================================" . PHP_EOL;
			$message .= "L'utilisateur actuel '$currentUsername' ne fait pas partie du groupe Web '$nomGroupeCible'." . PHP_EOL;
			$message .= "Pour corriger cela, exécutez la commande suivante :" . PHP_EOL . PHP_EOL;
			$message .= "    sudo usermod -aG $nomGroupeCible $currentUsername" . PHP_EOL . PHP_EOL;
			$message .= "⚠️  IMPORTANT : Déconnectez-vous et reconnectez-vous à votre session SSH" . PHP_EOL;
			$message .= "   pour appliquer les changements, puis relancez le script." . PHP_EOL;
			$message .= "=====================================================================" . PHP_EOL;

			throw new Exception($message);
		}
		return true;
    }
}

?>