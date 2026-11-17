<?php
namespace NAbySy ;

use xDBStateFullSet;

    Class xDB{

        public $Main ;
        public $DebugMode ;

        /**
         * Si vrai l'objet utilisera la connexion de la base de donnée master
         * @var bool
         */
        public bool $UseMasterLink = false;
        
        public function __construct(xNAbySyGS $NAbySyGS, ?bool $UseMasterDB = false){
            $this->Main = $NAbySyGS ;
            $this->DebugMode=$NAbySyGS->ActiveDebug ;
            if(isset($UseMasterDB)){
                $this->UseMasterLink = $UseMasterDB ;
            }
        }

        function ToArray($Reponse){
            $Liste=array();
            if ($Reponse){
                while ($row = $Reponse->fetch_assoc()) {
                    //array_push($Liste,$row);
                    $Liste[]=$row;
                }
            }
            return $Liste ;		
        }

        function ToJSON($ReponseMyQLi=null,$TableauArray=null){
            $Liste=array() ;
            $Liste = json_encode($Liste) ;
            if (isset($ReponseMyQLi)){
                $Liste=$this->ToArray($ReponseMyQLi);
                json_encode($Liste) ;
            }elseif (isset($TableauArray)) {
                $Liste = json_encode($TableauArray) ;
            }            
            return $Liste  ;		
        }

        public function utf8ize( $mixed ) {
            if (is_array($mixed)) {
                foreach ($mixed as $key => $value) {
                    $mixed[$key] = $this->utf8ize($value);
                }
            } elseif (is_string($mixed)) {
                return mb_convert_encoding($mixed, "UTF-8", "UTF-8");
            }
            return $mixed;
        }
        public function EscapedForJSON($value){
            $escapers = array("\\", "/", "\"", "\n", "\r", "\t", "\x08", "\x0c");
            $replacements = array("\\\\", "\\/", "\\\"", "\\n", "\\r", "\\t", "\\f", "\\b");

            return $this->utf8ize($value) ;
        }

        public function TableExiste($Table,$DBaseName=null){
            if(!xNAbySyGS::$TECHNOWEB_ACTIVE && $this->Main::$CanUseDBStateFullSet){
                if($DBaseName==null && $this->Main->MaBoutique != null){
                    $DBaseName=$this->Main->MaBoutique->DBName ;
                }
                if(isset($DBaseName)){
                    return xDBStateFullSet::tableExists($DBaseName,$Table);
                }
            }
            $TxSQL="SHOW TABLES like '".$Table."' " ;
            if (isset($DBaseName)){
                if(trim($DBaseName) !==''){
                    $TxSQL="SHOW TABLES FROM ".$DBaseName." like '".$Table."' " ;
                }
            }              
            $reponse=$this->Main->ReadWrite($TxSQL,true,null,false, $this->UseMasterLink);
            if (count($reponse->fetch_all())>=1){
                if ($this->DebugMode){
                    //xNAbySyGS::$Log->AddToLog( 'Table '.$this->Main->DataBase.'.'.$Table.' présent') ;
                }
                return true;
            }
            if ($this->DebugMode && xNAbySyGS::$LogLevel > 3){
                $Tx=$Table;
                if (isset($DBaseName)){
                    $Tx=$DBaseName.".".$Table ;
                }else{
                    $Tx=$this->Main->DataBase.".".$Table ;
                }
                xNAbySyGS::$Log->Write('Absence de la table '.$Tx);
            }
            return false;
        }

        public function CreateTable($NomTable,$DBaseName=null){
            $ChampID="ID";
            if (isset($DBaseName)){
                $NomTable="`".$DBaseName."`.".$NomTable." " ;
            }
            $TxSQL="CREATE TABLE  IF NOT EXISTS ".$NomTable." (
                ".$ChampID." INT(11) AUTO_INCREMENT PRIMARY KEY 
                );" ;
            if ($this->DebugMode && xNAbySyGS::$LogLevel>=4)
                echo '</br>Création de la Table '.$NomTable.': ' ;
            $ok=$this->Main->ReadWrite($TxSQL,true,null,false, $this->UseMasterLink) ;
            if ($ok>=1){
                if ($this->DebugMode && xNAbySyGS::$LogLevel>=4)
                    echo '...OK' ;
            }else{
                if ($this->DebugMode && xNAbySyGS::$LogLevel>=4)
                    echo '...ERREUR' ;
            }            
            return $ok ;
        }

        public function ChampsExiste($Table,$Champ,$DBaseName=null){
            if(!xNAbySyGS::$TECHNOWEB_ACTIVE && $this->Main::$CanUseDBStateFullSet && !$this->UseMasterLink){
                if($DBaseName==null && $this->Main->MaBoutique != null){
                    $DBaseName=$this->Main->MaBoutique->DBName ;
                }
                if(isset($DBaseName)){
                    return xDBStateFullSet::fieldExists($DBaseName,$Table,$Champ);
                }
            }

            if(!$this->TableExiste($Table,$DBaseName)){
                if($this->DebugMode && xNAbySyGS::$LogLevel>=4){
                    xNAbySyGS::$Log->AddToLog("La table ".$DBaseName.".".$Table." n'existe pas. Impossible de vérifier l'existence du champ ".$Champ);
                }
                return false;
            }

            $TxSQL="SHOW COLUMNS FROM ".$Table." like '".$Champ."' "  ;
            if (isset($DBaseName)){
                $TxSQL="SHOW COLUMNS FROM ".$DBaseName.".".$Table." like '".$Champ."' " ;
            }
            if ($this->DebugMode){
                /*
                echo '</br>Vérifions la présence du champ '.$Table.': '.$Champ ;
                */
                //$this->Main::$Log->Write('Vérifions la présence du champ '.$Table.': '.$Champ." Avec ".$TxSQL);
            }                
            $reponse=$this->Main->ReadWrite($TxSQL,true,null,false, $this->UseMasterLink);
            if (count($reponse->fetch_all())>=1){
                if ($this->DebugMode){
                    /* echo '...Présent</br>' ; */                    
                    //$this->Main::$Log->Write($Table.': '.$Champ.' présent');
                } 
                return true;               
            }
            if ($this->DebugMode){
                $Tx=$Table;
                if (isset($DBaseName)){
                    $Tx=$DBaseName.".".$Table ;
                }
                //$this->Main::$Log->Write('Absence du champ '.$Tx.".".$Champ);
            }
               
            return false;
        }

        public function AlterTable($NomTable,$NomChamp,$TypeVar='VARCHAR(255)',$AddOrChange='ADD',$ValDefaut='',$DBaseName=null){
            if (isset($DBaseName)){
                $NomTable="`".$DBaseName."`.`".$NomTable."` " ;
            }
            if (!isset($TypeVar)){
                $TypeVar = 'VARCHAR(255)';
            }
            if (!isset($AddOrChange)){
                $AddOrChange = 'ADD';
            }
            if (strtoupper(trim($AddOrChange)) == 'CHANGE'){
                $AddOrChange = "CHANGE COLUMN `".$NomChamp."` ";
            }
            if (!isset($ValDefaut)){
                $ValDefaut = '';
            }
            $TxSQL="ALTER TABLE ".$NomTable." ".$AddOrChange." `".$NomChamp."` ".$TypeVar." NOT NULL DEFAULT '".$ValDefaut."' " ;
            if(strtolower($AddOrChange)=='change'){
                $TxSQL="ALTER TABLE ".$NomTable." ".$AddOrChange." ".$NomChamp." ".$NomChamp." ".$TypeVar." NOT NULL DEFAULT '".$ValDefaut."' " ;
            }elseif(strtolower($AddOrChange)=='modify'){
                $TxSQL="ALTER TABLE ".$NomTable." ".$AddOrChange." ".$NomChamp." ".$TypeVar." NOT NULL DEFAULT '".$ValDefaut."' " ;
            }
            
            $TxSQL = str_replace("``","`",$TxSQL) ;
            
            $CanDebug = ($this->Main->ActiveDebug<0 || xNAbySyGS::$LogLevel>4) && xNAbySyGS::$LogLevel > 2 ;
            $ok=$this->Main->ReadWrite($TxSQL,true,null,$CanDebug, $this->UseMasterLink) ;
            if ($ok>=1){
                if ($this->DebugMode){
                    //echo '...OK' ;
                }                   
            }else{
                if ($this->DebugMode){
                    //echo '...ERREUR' ;
                    $this->Main::$Log->Write("ERR: Impossible de créer le champ avec ".$TxSQL);
                    $Err=new xErreur ;
                    $Err->TxErreur="ERR: Impossible de créer le champ ".$NomChamp." dans la table ".$NomTable ;
                    if(xNAbySyGS::$LogLevel>2){
                        $Err->Autres = "Avec la requete : ".$TxSQL ;
                        $Err->Source = __FILE__." LIGNE ". __LINE__ ;
                        $Err->SendAsJSON();
                    }
                }
                return false;
            }
            return true;
        }
        
        /**
         * Vérfie l'existence d'une base de donnée.
         * @param string|null $DBaseName Nom de la base de donnée. Si non fournit, le nom de la base de donnée par défaut sera utilisé.
         * @return bool 
         */
        public function DBExiste(string $DBaseName=null):bool{
            if(!xNAbySyGS::$TECHNOWEB_ACTIVE && $this->Main::$CanUseDBStateFullSet){
                if($DBaseName==null && $this->Main->MaBoutique != null){
                    $DBaseName=$this->Main->MaBoutique->DBName ;
                }
                if(isset($DBaseName)){
                    return xDBStateFullSet::databaseExists($DBaseName);
                }
            }
            if(!isset($DBaseName)){
               return false;
            }
            if (trim($DBaseName)==""){
                return false;
            }
            $TxSQL="SHOW DATABASES like '".$DBaseName."' " ;            
            // if ($this->DebugMode)
            //     echo '</br>Vérifions la Présence de la Table '.$Table.': '.$TxSQL ;
            $reponse=$this->Main->ReadWrite($TxSQL,null,null,null,$this->UseMasterLink);
            if($reponse->num_rows>0){
                return true;
            }            
            return false;
        }
    }

?>