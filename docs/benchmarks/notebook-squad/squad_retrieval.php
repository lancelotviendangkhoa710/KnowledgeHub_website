<?php
require '/deps/autoload.php';
require '/repo/backend/app/Models/NotebookDocumentChunk.php';
require '/repo/backend/app/Services/AI/NotebookRetriever.php';
use Illuminate\Database\Capsule\Manager as Capsule;
use App\Services\AI\NotebookRetriever;
$capsule = new Capsule;
$capsule->addConnection(['driver'=>'pgsql','host'=>'benchmark-db','port'=>5432,'database'=>'bench','username'=>'bench','password'=>'bench','charset'=>'utf8','schema'=>'public']);
$capsule->setAsGlobal(); $capsule->bootEloquent();
$db=$capsule->getConnection();
$db->statement('CREATE SCHEMA extensions');
$db->statement('CREATE EXTENSION vector WITH SCHEMA extensions');
$db->statement('CREATE TABLE notebook_document_chunks (id integer PRIMARY KEY, document_id integer, position integer, page integer, content text, embedding extensions.vector(384))');
$data=json_decode(file_get_contents('/bench/squad-vectors.json'),true,512,JSON_THROW_ON_ERROR);
foreach($data['chunks'] as $c) $db->insert('INSERT INTO notebook_document_chunks (id,document_id,position,page,content,embedding) VALUES (?,1,?,?,?,?::extensions.vector)',[$c['id'],$c['position'],$c['page'],$c['content'],'['.implode(',',$c['embedding']).']']);
$docs=collect([(object)['id'=>1,'chunk_count'=>count($data['chunks'])]]);
$retriever=new NotebookRetriever; $results=[];
foreach($data['questions'] as $q){
  $row=['id'=>$q['id'],'question'=>$q['question'],'answer'=>$q['answer'],'gold_chunk_ids'=>$q['gold_chunk_ids'],'terms'=>$q['terms']];
  foreach(['vector'=>[], 'hybrid'=>$q['terms']] as $kind=>$terms){
    $found=$retriever->retrieve($docs,[['embedding'=>$q['embedding'],'terms'=>$terms]]);
    $ids=$found->pluck('id')->all();
    $row[$kind]=['ids'=>$ids,'hit5'=>(bool)array_intersect(array_slice($ids,0,5),$q['gold_chunk_ids']),'hit_context'=>(bool)array_intersect($ids,$q['gold_chunk_ids'])];
  }
  $results[]=$row;
}
$summary=['questions'=>count($results),'chunks'=>count($data['chunks'])];
foreach(['vector','hybrid'] as $kind) foreach(['hit5','hit_context'] as $metric) $summary[$kind.'_'.$metric]=count(array_filter($results,fn($r)=>$r[$kind][$metric]));
file_put_contents('/bench/squad-results.json',json_encode(['summary'=>$summary,'results'=>$results],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
echo json_encode($summary,JSON_PRETTY_PRINT).PHP_EOL;
