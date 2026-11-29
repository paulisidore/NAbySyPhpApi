<?php
    /**
     * Module de gestion des Produits Non Enregistrés dans la base de donnée du stock
     * mais vendu sous forme générique tel que les fruits et légume et autre articles pas encore crée mais disponible
     * dans la salle de vente.
     */
    namespace NAbySy\GS\Stock ;

use NAbySy\GS\Boutique\xBoutique;
use NAbySy\ORM\xChampDB;
use NAbySy\ORM\xORMHelper;
use NAbySy\xNAbySyGS;

    class xProduitNC extends xProduit {
        public xCodeBarShema $CodeBarShema;

        private array $MaListeChamp;
        public bool $IsReady;
        public function __construct(xNAbySyGS $NAbySy,int $Id=null,$AutoCreateTable=false,$TableName='produitsnc', 
            xBoutique $Boutique=null, $CodeBar=null){
            if (!isset($TableName)){
                $TableName="produitsnc";
            }
            if ($TableName==""){
                $TableName="produitsnc";
            }
            
            parent::__construct($NAbySy,null,$AutoCreateTable,"produitsnc",$Boutique);
            $this->CodeBarShema=new xCodeBarShema($NAbySy);
            $this->MaListeChamp=[];
            $this->IsReady=true;
            if (isset($CodeBar)){
                if ($this->IsPdtNC($CodeBar)){
                    $this->ChargeCodeBar($CodeBar);
                }elseif($this->IsParamPdtNC($CodeBar, $PrixVente, $vCodeBar)){
                    if($vCodeBar != null){
                        $PrixVente=$PrixVente ?? 0;
                        $ParamNC=$this->GetParamPdtNC($vCodeBar, $PrixVente);
                        if(isset($ParamNC)){
                            $nPdtNC=$this->ConvertParamNCToPdtNC($ParamNC, $PrixVente);
                            $this->ChargePdtNC2($nPdtNC);
                        }
                    }
                    
                }
            }
        }

        /**
         * Indique si un CodeBar désigne un produit non classé
         */
        public function IsPdtNC($CodeB):bool{
            //On vérifie s'il s'agit un CodeBar NC
            $ListeC=" LENGTH(CODEBAR) AS LongCB, ".$this->CodeBarShema->Table.".* ";
            $Lst=$this->CodeBarShema->ChargeListe(null,null,$ListeC);
            
            if ($Lst->num_rows==0){
                return false;
            }
            while ($rw=$Lst->fetch_assoc()){
                $NcCode=$rw['CODEBAR'];
                $IdShema=$rw['ID'];
                $LongCB=$rw['LongCB'];
                $Critere="SUBSTRING('".$CodeB."', 1, ". $LongCB.") like CODEBAR and Id=".$IdShema;
                $Rep=$this->CodeBarShema->ChargeListe($Critere);
                //var_dump($Critere);
                if ($Rep->num_rows>0){
                    //On a trouvé
                    //var_dump($Rep);
                    if ((int)$rw['NBCHARMAX']<>0){
                        // on vérifie la taille du codebar pour plus de précision
                        //var_dump($rw);
                        if (strlen($CodeB) == (int)$rw['NBCHARMAX']){
                            return true;
                        }
                    }else{
                        return true;
                    }
                }
            }
            return false;
        }

        /**
         * Convertit un ParamPdtNC en xProduitNC
         * @param xORMHelper $ParamNC 
         * @return xProduitNC 
         */
        public function ConvertParamNCToPdtNC(xORMHelper $ParamNC, float &$PrixVente=0):xProduitNC{
            $nPdtNC=$this; //new xProduitNC($this->Main,-1,false,null,null,$ParamNC->CODEBAR);
            $PrecValeurAutoCreate=$nPdtNC->AutoCreate;
            $nPdtNC->AutoCreate=true;
            $nPdtNC->DESIGNATION=$ParamNC->LIBELLE;
            $nPdtNC->CODEBAR=$ParamNC->CODEBAR ;
            $nPdtNC->RETIRER_TVA=$ParamNC->RETIRER_TVA;
            $nPdtNC->PrixVenteTTC=$PrixVente;
            $nPdtNC->PrixAchatTTC=0;
            $nPdtNC->ID= -1;
            $nPdtNC->AutoCreate=$PrecValeurAutoCreate;
            return $nPdtNC;
        }

        /**
         * Vérifier si un codebar est paramétré dans la table paramventepdtnc
         * @param string $CodeBar Le codebar à vérifier
         * @param float $PrixVente Le prix de vente déduit du codebar si le codebar est paramétré
         * @return bool Retourne true si le codebar est paramétré, sinon false
         */
        public function IsParamPdtNC(string $CodeBar,  &$PrixVente=0, &$VraisCodeBar=null):bool{
            if($this->MySQL->TableExiste("paramventepdtnc")){
                //On va rajouter les parametres de vente du produit non classé additionnel
                $PdtNCAdd=new xORMHelper($this->Main,null,false,"paramventepdtnc");
                if(!$PdtNCAdd->TableIsEmpty()){
                    //On recherche si le codebar est paramétré dans la table paramventepdtnc en dédoublant le prix de vente
                    foreach($PdtNCAdd as $PdtNC){
                        $CodeBTrouve=$PdtNC->CODEBAR;
                        if(substr($CodeBar,0,strlen($CodeBTrouve)) === $CodeBTrouve){
                            //On va déduire le prix de vente, il suit le codebar paramétré dans la table paramventepdtnc
                            $PrixVente=substr($CodeBar,strlen($CodeBTrouve));
                            $PrixVente=(float)$PrixVente;
                            $VraisCodeBar=$CodeBTrouve;
                            return true;
                        }
                    }
                }
            }
            return false;
        }

        /**
         * Retourne le parametre de Codebar NC depuis la table paramventepdtnc si il existe, sinon retourne null
         * @param string $CodeBar 
         * @return null|xORMHelper 
         */
        public function GetParamPdtNC(string $CodeBar, float &$PrixVente=0):null|xORMHelper{
            if($this->MySQL->TableExiste("paramventepdtnc")){
                //On va rajouter les parametres de vente du produit non classé additionnel
                $PdtNCAdd=new xORMHelper($this->Main,null,false,"paramventepdtnc");
                if(!$PdtNCAdd->TableIsEmpty()){
                    
                    $Critere=" CODEBAR like '".$CodeBar."'";
                    $Lst=$PdtNCAdd->ChargeListe($Critere);
                    if($Lst->num_rows>0){
                        $rw=$Lst->fetch_assoc();
                        $PdtNCAdd=new xORMHelper($this->Main,$rw['ID'],false,"paramventepdtnc");
                        $PrecValeurAutoCreate=$PdtNCAdd->AutoCreate;
                        $PdtNCAdd->AutoCreate=true;
                        $PdtNCAdd->PrixVenteTTC = $PrixVente;
                        $PdtNCAdd->AutoCreate=$PrecValeurAutoCreate;
                        return $PdtNCAdd;
                    }
                }
            }
            return null;
        }

        /**
         * Retourne Shema correspondat au codebar non classé
         */
        public function GetShemaCodeBar($CodeB):?xCodeBarShema{
            //On vérifie s'il s'agit un CodeBar NC
            $ListeC=" LENGTH(CODEBAR) AS LongCB , ".$this->CodeBarShema->Table.".* ";
            $Lst=$this->CodeBarShema->ChargeListe(null,null,$ListeC);
            if ($Lst->num_rows==0){
                return null;
            }
            while ($rw=$Lst->fetch_assoc()){
                $NcCode=$rw['CODEBAR'];
                $IdShema=$rw['ID'];
                $LongCB=$rw['LongCB'];
                $Critere="SUBSTRING('".$CodeB."', 1, ". $LongCB.") like CODEBAR and Id=".$IdShema;
                $Rep=$this->CodeBarShema->ChargeListe($Critere);
                if ($Rep->num_rows>0){
                    //On a trouvé
                    if ((int)$rw['NBCHARMAX']<>0){
                        // on vérifie la taille du codebar pour plus de précision
                        if (strlen($CodeB) == (int)$rw['NBCHARMAX']){
                            $this->CodeBarShema=new xCodeBarShema($this->Main,$rw['ID'],$this->Main::GLOBAL_AUTO_CREATE_DBTABLE);
                            return $this->CodeBarShema;;
                        }
                    }else{
                        $this->CodeBarShema=new xCodeBarShema($this->Main,$rw['ID'],$this->Main::GLOBAL_AUTO_CREATE_DBTABLE);
                        return $this->CodeBarShema;
                    }
                }
            }
            return null;
        }

        public function ChargePdtNC($CodeB):bool{
            //var_dump($CodeB);
            if ($CodeB==''){
                return false;
            }
            $this->GetShemaCodeBar($CodeB);
            if ($this->CodeBarShema->Id<1){
                return false;
            }
            //var_dump($CodeB);
            $LenCode=strlen($this->CodeBarShema->CODEBAR);
            $PosPrix=$LenCode;
            if ($this->CodeBarShema->POSPRIX>$LenCode){
                if ($this->CodeBarShema->POSPRIX>0){
                    $PosPrix=$this->CodeBarShema->POSPRIX ;
                }
            }
            //var_dump(substr($CodeB,$PosPrix));
            $PrixVente=substr($CodeB,$PosPrix);
            $OffsetLen=(int)$this->CodeBarShema->NBCHARPRIX - (int)$this->CodeBarShema->NBCHARCHECKSUM;
            //var_dump($OffsetLen);
            if ($OffsetLen>0){
                $PrixVente=(int)substr($CodeB,$PosPrix,$OffsetLen);
            }            
            $this->MaListeChamp=[];

            $Chx=new xChampDB("ISCLOWN",1);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("IDCLOWN",$this->CodeBarShema->Id);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("CodeBar",$CodeB);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("PrixVenteTTC",$PrixVente);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("PrixAchatTTC",0);
            $this->MaListeChamp[]=$Chx;
            

            $Chx=new xChampDB("Designation",$this->CodeBarShema->Libelle);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("TVA",(int)$this->CodeBarShema->TVA);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("RETIRER_TVA",(int)$this->CodeBarShema->RETIRER_TVA);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("ID",(-1 * $this->CodeBarShema->Id));
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("IdProduit",(-1 * $this->CodeBarShema->Id));
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("NbUnite",1);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("UniteD","pcs");
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("UniteC","carton");
            $this->MaListeChamp[]=$Chx;

            foreach($this->MaListeChamp as $Champ){
                $NomChamp=$Champ->Nom;
                $this->$NomChamp = $Champ->Valeur;
            }

            $this->IsReady=true;
            return true ;
        }

        private function ChargePdtNC2(xProduitNC $oPdtNC):bool{
                        
            $this->MaListeChamp=[];
            $nPdtNC = $oPdtNC->ToObject();
            $PrixVente=$nPdtNC->PrixVenteTTC;

            $Chx=new xChampDB("ISCLOWN",1);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("IDCLOWN",-1);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("CodeBar",$nPdtNC->CODEBAR);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("PrixVenteTTC",$PrixVente);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("PrixAchatTTC",$nPdtNC->PrixAchatTTC);
            $this->MaListeChamp[]=$Chx;
            

            $Chx=new xChampDB("Designation",$nPdtNC->DESIGNATION);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("Nom",$nPdtNC->DESIGNATION);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("RETIRER_TVA",(int)$nPdtNC->RETIRER_TVA);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("TVA",(int)$nPdtNC->RETIRER_TVA);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("ID",$nPdtNC->ID);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("IdProduit",$nPdtNC->ID);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("NbUnite",1);
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("UniteD","pcs");
            $this->MaListeChamp[]=$Chx;

            $Chx=new xChampDB("UniteC","carton");
            $this->MaListeChamp[]=$Chx;

            foreach($this->MaListeChamp as $Champ){
                $NomChamp=$Champ->Nom;
                $this->$NomChamp = $Champ->Valeur;
            }
            $this->IsReady=true;
            return true ;
        }

        public function ChargeCodeBar($CodeB)
        {
            $this->ChargePdtNC($CodeB);
        }

        
        public function __get($NomChamp){
           
            //var_dump($this->CodeBarShema->Libelle);
            //var_dump($this->CodeBar);
            //var_dump($this->PrixVenteTTC);
            if (strtolower($NomChamp)==strtolower("Designation")){
                //On retourne la désignation du produits non classé
                
                //echo __CLASS__." ligne ".__LINE__." Il cherche le libellé ";
                //var_dump($this->CodeBarShema->Libelle);
                //return $this->CodeBarShema->Libelle;
            }
            if (strtolower($NomChamp)==strtolower("STOCK")){
                //On retourne le stock du produits non classé
                return 0;
            }
            if (strtolower($NomChamp)==strtolower("IMAGE")){
                //On retourne le nom du fichier image du produits non classé
                return "";
            }
            if (strtolower($NomChamp)==strtolower("SeuilCritique")){
                //On retourne le seuil critique du produits non classé
                return 0;
            }
           
            if (strtolower($NomChamp)==strtolower("ETAT")){
                //On retourne l'Etat du produits non classé
                return "A";
            }
            if (strtolower($NomChamp)==strtolower("VENTEDETAILLEE")){
                //On retourne l'Etat de vente au détail du produits non classé
                return "NON";
            }

            if (!isset($this->MaListeChamp)){
                $ListeChamp=$this->ToArray();
                foreach ($ListeChamp as $Champ){
                    if (strtolower($Champ['Nom'])==strtolower($NomChamp)){
                        return $Champ['Valeur'];
                    }
                }
                return '';
            }
            
            foreach ($this->MaListeChamp as $Champ){
                if (strtolower($Champ->Nom)==strtolower($NomChamp)){
                    //echo __CLASS__.": Line ".__LINE__." ".$NomChamp."=".$Champ->Valeur."</br>";
                    return $Champ->Valeur;
                }
            }

            //Retourne pour tous les autres
            //var_dump($NomChamp);
            //echo __CLASS__.": Line ".__LINE__." ".$NomChamp." Introuvable ici. Nombre de champ: ".count($this->MaListeChamp)."</br>";
            return "0";
            
        }

        public function Enregistrer(): bool{
            //On a pas besoin d'enregirter les données dans la base de stock

            return true;
        }
    }
?>