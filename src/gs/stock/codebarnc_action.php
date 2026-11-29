<?php

use NAbySy\GS\Stock\xCodeBarShema;
use NAbySy\GS\Stock\xProduitNC;
use NAbySy\xErreur;
use NAbySy\ORM\xORMHelper;
use NAbySy\xNAbySyGS;

    //include_once '../../nabysy_start.php' ;
    
    $PARAM=$_REQUEST;
    $nabysy=xNAbySyGS::getInstance();
    $Boutique=$nabysy->MaBoutique ;
    
    if (!isset($action)){
        //Il n'y a pas d'action, on retourne a la page précedente
        echo "Aucune Action!" ;
        exit;
    }

    $Err=new xErreur;
    $Err->TxErreur="Produit introuvable." ;
    $Err->OK=0;
    $Err->Source="codebarnc_action" ;
    if ($nabysy->ActiveDebug){
        $Err->Source=__FILE__ ;
    }

	switch ($action){
        case "PDTNC_GET_SHEMA":
            //Retourna liste des shema des code bar non classés
            $CodeBar=null ;			
            if (isset($PARAM['CODEBAR'])){
                $CodeBar=$PARAM['CODEBAR'] ;
            }
            $Id=null;
            if (isset($PARAM['ID'])){
                $Id=$PARAM['ID'] ;
            }
            $PdtNC=new xProduitNC($nabysy,$Id,false,null,null,$CodeBar);
            $Critere=null ;
            if ($PdtNC->Id>0){
                $Critere=" ID=".$PdtNC->IdClown ;
            }
            $Reponse="[]";
            $LstCB =new xCodeBarShema($nabysy);
            $Lst=$LstCB->ChargeListe($Critere);
            if ($Lst->num_rows){
                $Reponse=$LstCB->EncodeReponseSQLToJSON($Lst);
            }
            if($PdtNC->MySQL->TableExiste("paramventepdtnc")){
                //On va rajouter les parametres de vente du produit non classé additionnel
                $PdtNCAdd=new xORMHelper($nabysy,null,false,"paramventepdtnc");
                if(!$PdtNCAdd->TableIsEmpty()){
                    if(!$PdtNCAdd->ChampsExisteInTable("RETIRER_TVA")){
                        $PdtNCAdd->MySQL->AlterTable($PdtNCAdd->Table,"RETIRER_TVA","int(11)","ADD","1");
                    }
                    $Lst=$PdtNCAdd->ChargeListe();
                    $oReponse=json_decode($Reponse,true);
                    foreach($Lst as $ligne){
                        $CanAdd=false;
                        foreach($oReponse as $lignePrecedente){
                            if($lignePrecedente['CODEBAR']==$ligne['CODEBAR']){
                               break ; // On ignore les lignes déjà présentes dans la réponse
                            }
                            $CanAdd=true;
                        }
                       if($CanAdd){
                            $ligne['ID']=count($oReponse)+1;
                            $ligne['NBCHARMAX']=50;
                            $ligne['POSPRIX']=1;
                            $ligne['NBCHARPRIX']=-1;
                            $ligne['NBCHARCHECKSUM']=0;
                            $ligne['TVA']=$ligne['RETIRER_TVA'];
                            $oReponse[]=$ligne;
                        }
                    }
                    $Reponse = json_encode($oReponse) ;
                }

            }
            echo $Reponse ;
            exit ; 
        
        case "PDTNC_GET_VENTE":
                //Retourne uniquement les ligne de produit non classé dans les ventes 

            exit;

    }

?>