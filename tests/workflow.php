<?php
declare(strict_types=1);
$base=$argv[1]??'http://127.0.0.1:8096';
$email=$argv[2]??'';
$password=getenv('PRIME_POOL_TEST_PASSWORD');
if (!$password || !$email) {
    fwrite(STDERR,"Supply the admin email and PRIME_POOL_TEST_PASSWORD. Use a disposable demo database.\n");
    exit(1);
}
function verify(bool $ok,string $label): void { if(!$ok) throw new RuntimeException($label); }
function request(string $path,string $method='GET',?array $data=null,?int $expect=200,string $profile='public',bool $multipart=false): array {
    global $base;
    static $sessions=[];
    $h=curl_init($base.'/'.$path);
    $headers=['X-CSRF-Token: '.($sessions[$profile]['csrf']??'')];
    if (!$multipart) $headers[]='Content-Type: application/json';
    curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_CUSTOMREQUEST=>$method,
        CURLOPT_HTTPHEADER=>$headers,CURLOPT_COOKIE=>$sessions[$profile]['cookie']??'',CURLOPT_TIMEOUT=>8]);
    if($data!==null) curl_setopt($h,CURLOPT_POSTFIELDS,$multipart?$data:json_encode((object)$data,JSON_THROW_ON_ERROR));
    $response=curl_exec($h);
    verify(is_string($response),'HTTP request failed: '.curl_error($h));
    $status=curl_getinfo($h,CURLINFO_RESPONSE_CODE);
    $headerLength=curl_getinfo($h,CURLINFO_HEADER_SIZE);
    curl_close($h);
    $head=substr($response,0,$headerLength);
    $body=substr($response,$headerLength);
    if(preg_match('/^Set-Cookie:\s*([^;]+)/mi',$head,$match)) $sessions[$profile]['cookie']=$match[1];
    verify($status===$expect,"Expected $expect, got $status for $method $path: ".substr($body,0,250));
    $json=json_decode($body,true);
    if(isset($json['data']['csrf'])) $sessions[$profile]['csrf']=$json['data']['csrf'];
    return $json??['html'=>$body];
}
function api(string $resource,string $method='GET',?array $data=null,int $expect=200,string $profile='public'): array {
    return request('api.php?resource='.$resource,$method,$data,$expect,$profile);
}
api('session');
api('session',profile:'staff');
api('session','POST',['email'=>$email,'password'=>$password],profile:'staff');
api('requests',expect:401);
$slots=api('availability')['data'];
verify(count($slots)>=2,'At least two slots are required');
$slot=(int)$slots[0]['id'];
$data=['slot_id'=>$slot,'client_kind'=>'company','client_name'=>'ADS Demo Client','mobile'=>'+63999'.random_int(1000000,9999999),'contact_method'=>'Email',
 'site_area'=>'Zamboanga City','project_type'=>'Residential Pool','nature'=>'New Construction','features'=>['Waterfall','Other'],
 'feature_other'=>'A fictional water feature','facilities'=>['Existing Pool']];
api('booking','POST',$data,422);
$data+=['contact_person'=>'Test Contact','email'=>'fake@example.test'];
$first=api('booking','POST',$data,201)['data'];
verify((bool)preg_match('/^CRF-\d{4}-\d{4,}$/',$first['form_number']),'Request number was not assigned');
verify(!in_array($slot,array_map('intval',array_column(api('availability')['data'],'id')),true),'Pending slot remained visible');
api('booking','POST',$data,409);
api('requests&id='.$first['id'],'PATCH',['decision'=>'declined'],profile:'staff');
verify(in_array($slot,array_map('intval',array_column(api('availability')['data'],'id')),true),'Declined slot was not released');
$second=api('booking','POST',$data,201)['data'];
$id=$second['id'];
api('requests&id='.$id,'PATCH',['decision'=>'approved'],profile:'staff');
api('requests&id='.$id,'PATCH',['decision'=>'declined'],409,'staff');
$ref=$second['form_number'];
verify(in_array($id,array_column(api('requests&q='.$ref,profile:'staff')['data'],'id')),'CRF search failed');
api('requests&id='.$id,'PATCH',['action'=>'meeting','outcome'=>'proceed'],409,'staff');
$legacy=preg_replace('/^CRF-/','PSA-',$ref);
verify(in_array($id,array_column(api('requests&q='.$legacy,profile:'staff')['data'],'id')),'Legacy receipt lookup failed');
$move=['action'=>'reschedule','slot_id'=>(int)$slots[1]['id']];
api('requests&id='.$id,'PATCH',['action'=>'reschedule','slot_id'=>$slot],409,'staff');
$second=api('requests&id='.$id,'PATCH',$move,200,'staff')['data'];
verify(in_array($slot,array_map('intval',array_column(api('availability')['data'],'id')),true),'Old slot not released');
$cancelId=api('booking','POST',$data,201)['data']['id'];
api('requests&id='.$cancelId,'PATCH',['decision'=>'approved'],200,'staff');
api('requests&id='.$cancelId,'PATCH',['action'=>'cancel'],422,'staff');
$cancelled=api('requests&id='.$cancelId,'PATCH',['action'=>'cancel','reason'=>'Test cancellation'],200,'staff')['data'];
verify($cancelled['status']==='cancelled' && in_array($slot,array_map('intval',array_column(api('availability')['data'],'id')),true),'Cancellation failed');
$beforeAppointment=(new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->modify('-1 minute')->format('Y-m-d\TH:i');
api('requests&id='.$id,'PATCH',['action'=>'meeting','outcome'=>'proceed','met_early'=>'1','needs_visit'=>'1','visit'=>$beforeAppointment],422,'staff');
$future=(new DateTimeImmutable($second['starts_at']))->modify('+5 days')->format('Y-m-d\TH:i');
$meeting=api('requests&id='.$id,'PATCH',['action'=>'meeting','outcome'=>'proceed','met_early'=>'1','needs_visit'=>'1','visit'=>$future],profile:'staff')['data'];
verify($meeting['meeting']['visit']!==null && count($meeting['features'])===2,'Meeting or optional features were lost');
$today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->format('Y-m-d');
api('projects&id='.$id,'POST',['project_status'=>'ongoing','started_on'=>$today],profile:'staff');
api('projects&id='.$id,'PATCH',['project_status'=>'completed','started_on'=>$today,'completed_on'=>$today],409,'staff');
api('requests&id='.$id,'PATCH',['action'=>'cancel','reason'=>'Invalid after meeting'],409,'staff');
api('requests&id='.$id,'PATCH',['action'=>'meeting','outcome'=>'proceed'],409,'staff');
$ongoingPage=request('admin.php?tab=request&id='.$id,profile:'staff')['html'];
verify(str_contains($ongoingPage,'Update project') && !str_contains($ongoingPage,'value="meeting"'),'Ongoing record exposes a meeting editor');
$project=api('projects&id='.$id,'PATCH',['project_status'=>'completed','started_on'=>$today,'completed_on'=>$today,
    'cancel_visit'=>'1','visit_reason'=>'Client cancelled the visit'],profile:'staff')['data'];
verify($project['status']==='completed','Project was not completed');
verify(str_contains(request('admin.php?tab=projects&q='.$ref,profile:'staff')['html'],'id='.$id.'#project'),'Project search failed');
$print=request('admin.php?tab=print&id='.$id,profile:'staff')['html'];
verify(str_contains($print,'Client Request Form') && str_contains($print,$second['form_number']),'Print form missing reference');
$company=array_column(api('company',profile:'staff')['data'],'id','slug');
if (isset($company['hero'])) {
    api('company&id='.$company['hero'],'PATCH',['slug'=>'renamed'],409,'staff');
    api('company&id='.$company['hero'],'PATCH',['published'=>'0'],409,'staff');
}
$teamTitle='Team fixture '.bin2hex(random_bytes(4));
$teamLink='https://example.test/member';
$teamEntry=['title'=>$teamTitle,'external_url'=>$teamLink,'published'=>'0'];
api('team','POST',['external_url'=>'mailto:fixture@example.test']+$teamEntry,422,'staff');
$teamId=api('team','POST',$teamEntry,201,'staff')['data']['id'];
api('team&id='.$teamId,expect:404);
api('team&manage=1',expect:401);
verify(in_array($teamId,array_column(api('team&manage=1',profile:'staff')['data'],'id'),true),'Staff manage team API missed draft');
$about='index.php?page=about';
verify(!str_contains(request($about)['html'],$teamTitle),'Unpublished team member is visible');
api('team&id='.$teamId,'PATCH',['published'=>'1'],200,'staff');
verify(api('team&id='.$teamId)['data']['external_url']===$teamLink,'Public team API failed for published member');
$aboutHtml=request($about)['html'];
verify(str_contains($aboutHtml,'id="team-portfolios"') && str_contains($aboutHtml,'Luis Miguel Alfaro')
    && str_contains($aboutHtml,'https://ads-portfolio-zocw.netlify.app/'),'Seeded portfolio missing on About Us');
verify(str_contains($aboutHtml,$teamTitle)
    && str_contains($aboutHtml,'href="'.$teamLink.'"'),'Published portfolio link was missing on About Us');
verify(str_contains(request('index.php?page=search&type=team&q='.rawurlencode($teamTitle))['html'],
    'page=about#entry-'.$teamId),'Team search did not link to the member');
api('team&id='.$teamId,'DELETE',[],200,'staff');
verify(!str_contains(request($about)['html'],$teamTitle),'Deleted team member is visible');
$cms=['title'=>'Disposable test project','slug'=>'test-'.bin2hex(random_bytes(5)),'description'=>'Fixture','published'=>'0'];
$record=api('portfolio','POST',$cms,201,'staff')['data']['id'];
api('portfolio&id='.$record,expect:404);
$searchPath='index.php?page=search&q='.rawurlencode($cms['title']);
verify(str_contains(request($searchPath)['html'],'No results for'),'Draft portfolio entry was visible in public search');
request('admin.php?tab=cms&kind=portfolio&id='.$record,'POST',[
    'action'=>'image','kind'=>'portfolio','id'=>$record,'alt'=>'Fixture photograph',
    'image'=>new CURLFile(dirname(__DIR__).'/public/assets/lapaz-1.webp','image/webp','demo.webp')
],303,'staff',true);
$uploaded=api('portfolio&manage=1&id='.$record,profile:'staff')['data']['images'][0];
$disk=dirname(__DIR__).'/storage/'.$uploaded['path'];
verify(is_file($disk),'Upload was not stored');
request('media.php?id='.$uploaded['id'],expect:404);
api('portfolio&id='.$record,'PATCH',['published'=>'1'],profile:'staff');
api('portfolio&id='.$record);
verify(str_contains(request($searchPath)['html'],'page=project&amp;id='.$record),'Published portfolio entry was missing from public search');
request('media.php?id='.$uploaded['id']);
$batch=request('admin.php?tab=print','POST',['action'=>'print','ids[0]'=>$first['id'],'ids[1]'=>$id],200,'staff',true)['html'];
verify(substr_count($batch,'class="print-sheet"')===2,'Batch print did not contain both requests');
api('portfolio&id='.$record,'DELETE',[],profile:'staff');
api('portfolio&id='.$record,expect:404);
clearstatcache(true,$disk);
verify(!is_file($disk),'Deleted upload remained on disk');
foreach(['dashboard','slots','requests','projects','cms','notifications','messages','activity','accounts'] as $tab) {
    $body=request('admin.php?tab='.$tab,profile:'staff')['html'];
    verify(!str_contains($body,'could not complete') && str_contains($body,'Operations'),"Staff tab failed: $tab");
}
$teamCms=request('admin.php?tab=cms&kind=team',profile:'staff')['html'];
verify(!str_contains($teamCms,'could not complete') && str_contains($teamCms,'Team portfolios') && str_contains($teamCms,'Luis Miguel Alfaro'),'Team CMS tab failed');
$seriesDate=(new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->modify('+35 days');
$series=['action'=>'slot_series','from'=>$seriesDate->format('Y-m-d'),'through'=>$seriesDate->format('Y-m-d'),
    'times'=>'09:17 13:23','weekdays[0]'=>$seriesDate->format('N')];
request('admin.php?tab=slots','POST',$series,303,'staff',true);
$seriesSlots=array_values(array_filter(api('slots',profile:'staff')['data'],
    fn($entry)=>str_starts_with($entry['starts_at'],$series['from'])));
verify(count($seriesSlots)===2,'Recurring time slots were not created');
$closed=$seriesSlots[0];
api('slots&id='.$closed['id'],'PATCH',['is_open'=>'0','starts_at'=>str_replace(' ','T',substr($closed['starts_at'],0,16))],200,'staff');
request('admin.php?tab=slots','POST',$series,303,'staff',true);
$slotStates=array_column(api('slots',profile:'staff')['data'],'is_open','id');
verify((int)$slotStates[$closed['id']]===0,'Repeated series reopened a closed slot');
$staffEmail='test-'.bin2hex(random_bytes(4)).'@example.test';
$initial=bin2hex(random_bytes(9));
$newPassword=bin2hex(random_bytes(9));
request('admin.php?tab=accounts','POST',['action'=>'staff','email'=>$staffEmail,'password'=>$initial],303,'staff',true);
api('session',profile:'limited');
api('session','POST',['email'=>$staffEmail,'password'=>$initial],profile:'limited');
request('admin.php?tab=accounts',expect:403,profile:'limited');
$issued=request('admin.php?tab=accounts','POST',['action'=>'issue_reset','email'=>$staffEmail],200,'staff',true)['html'];
verify((bool)preg_match('/<code>([a-f0-9]{64})<\/code>/',$issued,$match),'Reset code not shown to owner');
request('admin.php?tab=reset','POST',['action'=>'reset','token'=>$match[1],'password'=>$newPassword],303,'public',true);
api('requests',expect:401,profile:'limited');
api('session',profile:'limited');
api('session','POST',['email'=>$staffEmail,'password'=>$newPassword],profile:'limited');
$limitedId=api('session',profile:'limited')['data']['admin']['id'];
request('admin.php?tab=accounts','POST',['action'=>'access','id'=>$limitedId,'enabled'=>'0'],303,'staff',true);
api('requests',expect:401,profile:'limited');
api('session','POST',['email'=>$staffEmail,'password'=>$newPassword],401,'limited');
request('admin.php?tab=accounts','POST',['action'=>'access','id'=>$limitedId,'enabled'=>'1'],303,'staff',true);
api('session','POST',['email'=>$staffEmail,'password'=>$newPassword],200,'limited');
echo "CRF search, booking, rescheduling, cancellation, meeting dates, appointment decisions, project tracking, single/batch print, CMS CRUD, protected uploads, staff roles and password reset passed.\n";
