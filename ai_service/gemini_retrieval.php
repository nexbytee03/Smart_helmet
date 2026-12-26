<?php
declare(strict_types=1);

function emergency_gemini_summary(string $areaKey,array $origin,array $hazard,array $order,array $services,bool $generateSummary):array
{
$localSettings=is_file(__DIR__.'/../config/local.php')?require __DIR__.'/../config/local.php':[];$geminiApiKey=(string)(getenv('HELMET_GEMINI_API_KEY')?:($localSettings['gemini_api_key']??''));$aiModel=(string)(getenv('HELMET_GEMINI_MODEL')?:'gemini-3.5-flash-lite');$embedModel=(string)(getenv('HELMET_GEMINI_EMBEDDING_MODEL')?:'gemini-embedding-001');
$summary='Services are ranked by straight-line distance from '.$areaKey.'. Confirm service and availability directly using the listed contacts.';$summaryItems=[];$aiUsed=false;$usedModel=null;$ragUsed=false;$retrievedSources=[];$indexPath=__DIR__.'/emergency_vector_index.json';
if($generateSummary){
 if($geminiApiKey!==''&&preg_match('/^[a-z0-9.-]+$/i',$aiModel)&&preg_match('/^[a-z0-9.-]+$/i',$embedModel)&&is_file($indexPath)&&function_exists('curl_init')){
  $index=json_decode((string)file_get_contents($indexPath),true);$documents=($index['embedding_model']??'')===$embedModel?($index['documents']??[]):[];$dimensions=(int)($index['dimensions']??0);
  $nearby=[];
  foreach($order as $category){
      $nearby[$category]=array_map(static fn($item)=>['name'=>$item['name'],'distance_km'=>$item['distance_km']],array_slice($services[$category],0,3));
  }
  $queryText='Emergency directory near '.$areaKey.' in Dhaka. Hazard status: '.$hazard['status']
      .'. Active helmet flags: '.implode(', ',$hazard['active_flags'])
      .'. Service priorities and nearby candidates: '.json_encode($nearby,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
  $embeddingResponse=emergency_gemini_post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($embedModel).':embedContent',$geminiApiKey,['model'=>'models/'.$embedModel,'content'=>['parts'=>[['text'=>$queryText]]],'taskType'=>'RETRIEVAL_QUERY','outputDimensionality'=>$dimensions]);
  $queryVector=$embeddingResponse['embedding']['values']??[];$ranked=[];
  if($dimensions>0&&count($queryVector)===$dimensions){foreach($documents as $doc){$vector=$doc['vector']??[];if(count($vector)!==$dimensions)continue;$dot=0.0;$normA=0.0;$normB=0.0;foreach($queryVector as $i=>$value){$a=(float)$value;$b=(float)$vector[$i];$dot+=$a*$b;$normA+=$a*$a;$normB+=$b*$b;}if($normA>0&&$normB>0){$doc['_score']=$dot/(sqrt($normA)*sqrt($normB));$ranked[]=$doc;}}}
  $rankedById=array_column($ranked,null,'id');
  $retrieved=[];
  foreach($order as $category){
      $candidates=[];
      foreach($services[$category] as $service){
          $doc=$rankedById[$service['retrieval_id']]??null;
          if($doc!==null)$candidates[]=$doc;
      }
      usort($candidates,static fn($a,$b)=>$b['_score']<=>$a['_score']);
      foreach(array_slice($candidates,0,4) as $doc){
          $retrieved[$category][]=$doc;
      }
  }
  if($retrieved){$ragUsed=true;$context=[];foreach($retrieved as $category=>$records){foreach($records as $doc){$meta=$doc['metadata']??[];$distance=null;if(is_numeric($meta['latitude']??null)&&is_numeric($meta['longitude']??null))$distance=round(emergency_distance_km((float)$origin['latitude'],(float)$origin['longitude'],(float)$meta['latitude'],(float)$meta['longitude']),1);$context[]=['record_number'=>count($context)+1,'retrieval_id'=>$doc['id'],'service_category'=>$category,'name'=>$doc['name']??'Emergency service','record_type'=>$doc['kind']??'directory','retrieved_text'=>$doc['text']??'','distance_from_worksite_km'=>$distance,'metadata'=>$meta];$retrievedSources[]=['service_category'=>$category,'name'=>$doc['name']??'Emergency service','kind'=>$doc['kind']??'directory','source'=>$meta['source_url']??$meta['source']??''];}}
   $facts=['worksite'=>$areaKey,'hazard_status'=>$hazard['status'],'active_helmet_flags'=>$hazard['active_flags'],
       'service_priority'=>$order,'retrieved_emergency_records'=>$context];
   $payload=['systemInstruction'=>['parts'=>[['text'=>'Select exactly one record_number from each available service category. Use only the retrieved emergency records. Follow the supplied service priority and omit categories with no records. Return the selected record numbers as JSON.']]],'contents'=>[['role'=>'user','parts'=>[['text'=>json_encode($facts,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)]]]],'generationConfig'=>['maxOutputTokens'=>512,'responseMimeType'=>'application/json','responseSchema'=>['type'=>'ARRAY','items'=>['type'=>'INTEGER']]]];
   $fallbackModel=$aiModel==='gemini-3.5-flash-lite'?'gemini-3.6-flash':'gemini-3.5-flash-lite';
   foreach([$aiModel=>12,$fallbackModel=>25] as $model=>$timeout){
       $request=$payload;
       if(in_array($model,['gemini-3.5-flash-lite','gemini-3.6-flash'],true)){
           $request['generationConfig']['thinkingConfig']=['thinkingLevel'=>'MINIMAL'];
       }
       $response=emergency_gemini_post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($model).':generateContent',$geminiApiKey,$request,$timeout);
       $candidate=$response['candidates'][0]??[];
       $parts=$candidate['content']['parts']??[];
       $generated=trim(implode(' ',array_map(static fn($part)=>empty($part['thought'])?(string)($part['text']??''):'',$parts)));
       if(($candidate['finishReason']??'')!=='STOP')continue;
       $summaryItems=emergency_summary_items($generated,$context,$order);
       if($summaryItems){
           $summary=implode("\n",array_map(static fn($item)=>$item['name'],$summaryItems));
           $aiUsed=true;
           $usedModel=$model;
           break;
       }
   }
  }
 }
}
return ['summary'=>$summary,'summary_items'=>$summaryItems,'ai_generated'=>$aiUsed,'ai_model'=>$usedModel,
    'rag_used'=>$ragUsed,'retrieved_sources'=>$retrievedSources,'vector_index_ready'=>is_file($indexPath),
    'gemini_enabled'=>$geminiApiKey!==''];
}

function emergency_summary_items(string $generated,array $context,array $order):array
{
    $choices=json_decode($generated,true);
    if(!is_array($choices)||$choices!==array_values($choices))return [];
    $records=array_column($context,null,'record_number');
    $byCategory=[];
    foreach($context as $record)$byCategory[$record['service_category']][]=$record;
    $selected=[];
    foreach($choices as $number){
        if(!is_int($number)||!isset($records[$number]))return [];
        $record=$records[$number];
        $category=$record['service_category'];
        if(isset($selected[$category]))return [];
        $selected[$category]=$number;
    }
    $items=[];
    foreach($order as $category){
        $candidates=$byCategory[$category]??[];
        if(!$candidates)continue;
        if(!isset($selected[$category]))return [];
        $preferred=$selected[$category];
        $alternatives=array_values(array_filter($candidates,static fn($record)=>$record['record_number']!==$preferred));
        foreach([$records[$preferred],...array_slice($alternatives,0,2)] as $record){
            $items[]=['category'=>$category,'retrieval_id'=>$record['retrieval_id'],'name'=>$record['name'],
                'distance_km'=>$record['distance_from_worksite_km']];
        }
    }
    return $items;
}

function emergency_gemini_post(string $url,string $apiKey,array $payload,int $timeout=12):?array{$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>$timeout,CURLOPT_HTTPHEADER=>['Content-Type: application/json','x-goog-api-key: '.$apiKey],CURLOPT_POSTFIELDS=>json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);$body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);if(!is_string($body)||$status<200||$status>=300)return null;$decoded=json_decode($body,true);return is_array($decoded)?$decoded:null;}
