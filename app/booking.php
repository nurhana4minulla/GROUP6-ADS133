<?php
declare(strict_types=1);

const CONTACT = ['Call','SMS','Viber','Email','Facebook Messenger','Other'];
const TYPES = ['Residential Pool','Commercial Pool','Resort / Hotel','Government Project','School / Institutional','Water Supply / Drilling','Water Treatment System','Swimming Pool Renovation','Pool Equipment Supply','Pool Maintenance','Solar / Electrical System','Other'];
const NATURE = ['New Construction','Renovation / Rehabilitation','Supply Only','Design Only','Design & Construction','Installation Only','Repair / Replacement','Consultation','Other'];
const POOL_TYPES = ['Skimmer','Overflow','Infinity','Indoor','Outdoor','Other'];
const SHAPES = ['Rectangular','L-Shape','Freeform','Custom','Other'];
const FEATURES = ['Jacuzzi / Spa','Kiddie Pool','Waterfall','Water Curtain','Fountain','Pool Lighting','Pool Heating','Automatic Pool Cover','Salt Chlorination','Filtration System','Automatic Dosing System','Other'];
const FACILITIES = ['None','Existing Pool','Existing Water System','Existing Electrical System','Existing Pump Room','Existing Plumbing','Other'];
const ACCESS = ['Easily Accessible','Limited Access','Difficult Access'];
const EVENTS = ['confirmation','cancelled','appointment_reminder','site_reminder','ongoing','completed'];

function availability(): array {
    return rows("SELECT s.id,s.starts_at FROM slots s LEFT JOIN requests r ON r.active_slot=s.id
        WHERE s.is_open=1 AND r.id IS NULL AND s.starts_at>NOW() ORDER BY s.starts_at LIMIT 180");
}
function options_input(array $data, string $key, array $options): array {
    $values = $data[$key] ?? [];
    if (!is_array($values) || count($values) > count($options)) fail('Check the '.str_replace('_',' ',$key).' selection.');
    foreach ($values as $value) if (!in_array($value,$options,true)) fail('Invalid selection.');
    return array_values(array_unique($values));
}
function dimension(array $data, string $key): ?string {
    $value = field($data,$key,8);
    if ($value !== null && (!preg_match('/^\d{1,5}(\.\d{1,2})?$/D',$value) || (float)$value <= 0)) fail('Pool measurements must be positive numbers in metres.');
    return $value;
}
function rebook_lookup(string $token): ?array {
    if (!preg_match('/^[a-f0-9]{32,64}$/D',$token)) return null;
    $row = one("SELECT id FROM requests WHERE rebook_token=? AND status='cancelled' AND rebook_token_used_at IS NULL",[$token]);
    if (!$row || one('SELECT id FROM requests WHERE rescheduled_from_id=?',[$row['id']])) return null;
    return request_detail((int)$row['id']);
}
function rebook_prefill(array $original): array {
    $pool = $original['pool'] ?? [];
    $features = array_column($original['features'] ?? [],'feature');
    $featureOther = array_column($original['features'] ?? [],'other_detail','feature')['Other'] ?? null;
    $facilities = array_column($original['facilities'] ?? [],'facility');
    $facilityOther = array_column($original['facilities'] ?? [],'other_detail','facility')['Other'] ?? null;
    $nameParts=preg_split('/\s+/',trim((string)$original['client_name']),2);
    $personParts=preg_split('/\s+/',trim((string)$original['contact_person']),2);
    $methods=[];
    if (is_string($original['contact_method'])) {
        foreach (explode(',',$original['contact_method']) as $method) {
            $method=trim($method);
            if ($method==='Mobile Call / SMS') {
                $methods[]='Call';
                $methods[]='SMS';
                continue;
            }
            if ($method==='Messenger') $method='Facebook Messenger';
            if ($method!=='' && in_array($method,CONTACT,true)) $methods[]=$method;
        }
    }
    $messengerDetail=null;
    $contactOther=$original['contact_other'] ?? null;
    if ($contactOther) {
        if (preg_match('/(?:^|; )Facebook Messenger: (.*?)(?=; Other: |$)/',$contactOther,$match)) {
            $messengerDetail=trim($match[1]);
        }
        if (preg_match('/(?:^|; )Other: (.*)$/',$contactOther,$match)) {
            $contactOther=trim($match[1]);
        } elseif (str_starts_with($contactOther,'Facebook Messenger: ')) {
            $contactOther=null;
        }
    }
    return [
        'client_kind'=>$original['client_kind'],
        'client_name'=>$original['client_name'],
        'company_name'=>$original['client_kind']==='company'?$original['client_name']:null,
        'first_name'=>$original['client_kind']==='individual'?($nameParts[0]??null):null,
        'last_name'=>$original['client_kind']==='individual'?($nameParts[1]??null):null,
        'contact_person'=>$original['contact_person'],
        'contact_person_first_name'=>$original['client_kind']==='company'?($personParts[0]??null):null,
        'contact_person_last_name'=>$original['client_kind']==='company'?($personParts[1]??null):null,
        'mobile'=>$original['mobile'],
        'contact_method'=>$methods,
        'messenger_detail'=>$messengerDetail,
        'contact_other'=>$contactOther,
        'email'=>$original['email'],
        'site_area'=>$original['site_area'],
        'project_name'=>$original['project_name'],
        'project_type'=>$original['project_type'],
        'project_other'=>$original['project_other'],
        'nature'=>$original['nature'],
        'nature_other'=>$original['nature_other'],
        'notes'=>$original['notes'],
        'pool_type'=>$pool['pool_type'] ?? null,
        'pool_other'=>$pool['type_other'] ?? null,
        'shape'=>$pool['shape'] ?? null,
        'shape_other'=>$pool['shape_other'] ?? null,
        'length_m'=>$pool['length_m'] ?? null,
        'width_m'=>$pool['width_m'] ?? null,
        'depth_m'=>$pool['depth_m'] ?? null,
        'features'=>$features,
        'feature_other'=>$featureOther,
        'facilities'=>$facilities,
        'facility_other'=>$facilityOther,
    ];
}
function submit_request(array $data): array {
    if (field($data,'website') !== null) fail('Request rejected.');
    $rebookToken = field($data,'rebook_token',64);
    if ($rebookToken !== null) {
        $original = rebook_lookup($rebookToken);
        if (!$original) fail('This rebooking link is invalid or has already been used.',409);
        foreach (rebook_prefill($original) as $k=>$v) {
            if (!array_key_exists($k,$data) && $v !== null) $data[$k] = $v;
        }
    }
    $slot = id($data['slot_id'] ?? null);
    $kind = choice($data,'client_kind',['individual','company']);
    if ($kind === 'company') {
        $name = field($data,'company_name',160,false) ?? field($data,'client_name',160,true);
        $firstPerson = field($data,'contact_person_first_name',160,false);
        $lastPerson = field($data,'contact_person_last_name',160,false);
        if ($firstPerson===null && $lastPerson===null) $person=field($data,'contact_person',160,true);
        else {
            if ($firstPerson===null || $lastPerson===null) fail('Enter both the representative first and last name.');
            $person=trim($firstPerson.' '.$lastPerson);
        }
    } else {
        $firstName = field($data,'first_name',160,false);
        $lastName = field($data,'last_name',160,false);
        if ($firstName===null && $lastName===null) $name=field($data,'client_name',160,true);
        else {
            if ($firstName===null || $lastName===null) fail('Enter both first and last name.');
            $name=trim($firstName.' '.$lastName);
        }
        $person = null;
    }
    $mobile = preg_replace('/[\s()-]/','',field($data,'mobile',30,true));
    if (!preg_match('/^(?:09|\+639|639)\d{9}$/D',$mobile)) fail('Enter a valid Philippine mobile number.');
    if (str_starts_with($mobile,'09')) $mobile = '+63'.substr($mobile,1);
    if (str_starts_with($mobile,'63')) $mobile = '+'.$mobile;
    $rawContacts = $data['contact_method'] ?? null;
    if (is_array($rawContacts)) {
        if (count($rawContacts)>count(CONTACT)) fail('Check the preferred contact methods.');
        $contacts=[];
        foreach ($rawContacts as $method) {
            if (!is_string($method)) fail('Invalid preferred contact method.');
            $normalised=match ($method) {
                'Mobile Call / SMS'=>['Call','SMS'],
                'Messenger'=>['Facebook Messenger'],
                default=>in_array($method,CONTACT,true)?[$method]:fail('Invalid preferred contact method.')
            };
            array_push($contacts,...$normalised);
        }
        $contacts=array_values(array_unique($contacts));
    } elseif (is_string($rawContacts) && $rawContacts !== '') {
        $contacts = match ($rawContacts) {
            'Call','SMS','Facebook Messenger','Email','Viber','Other'=>[$rawContacts],
            'Mobile Call / SMS'=>['Call','SMS'],
            'Messenger'=>['Facebook Messenger'],
            default=>fail('Invalid preferred contact method.')
        };
    } else {
        fail('Choose at least one preferred contact method.');
    }
    if (in_array('Messenger',$contacts,true)) {
        $contacts=array_values(array_diff($contacts,['Messenger']));
        if (!in_array('Facebook Messenger',$contacts,true)) $contacts[]='Facebook Messenger';
    }
    $contact = implode(', ',array_slice($contacts,0,5));
    $detailParts=[];
    if (in_array('Facebook Messenger',$contacts,true)) $detailParts[]='Facebook Messenger: '.field($data,'messenger_detail',160,true);
    if (in_array('Other',$contacts,true)) $detailParts[]='Other: '.field($data,'contact_other',160,true);
    $contactOther=$detailParts ? implode('; ',$detailParts) : null;
    $email = field($data,'email',254,in_array('Email',$contacts,true));
    if ($email !== null && !filter_var($email,FILTER_VALIDATE_EMAIL)) fail('Enter a valid email address.');
    $site = field($data,'site_area',160,true);
    $type = choice($data,'project_type',TYPES);
    $typeOther = $type === 'Other' ? field($data,'project_other',160,true) : null;
    $nature = choice($data,'nature',NATURE);
    $natureOther = $nature === 'Other' ? field($data,'nature_other',160,true) : null;
    $project = field($data,'project_name',200) ?? mb_substr($name.' — '.($typeOther ?? $type),0,200);
    $notes = field($data,'notes',3000);
    $pool = choice($data,'pool_type',POOL_TYPES,false);
    $shape = choice($data,'shape',SHAPES,false);
    $poolData = [$pool,$pool==='Other'?field($data,'pool_other',160,true):null,$shape,
        $shape==='Other'?field($data,'shape_other',160,true):null,dimension($data,'length_m'),dimension($data,'width_m'),dimension($data,'depth_m')];
    $features = options_input($data,'features',FEATURES);
    $facilities = options_input($data,'facilities',FACILITIES);
    if (in_array('None',$facilities,true) && count($facilities)>1) fail('Choose “None” by itself for existing facilities.');
    $featureOther = in_array('Other',$features,true) ? field($data,'feature_other',160,true) : null;
    $facilityOther = in_array('Other',$facilities,true) ? field($data,'facility_other',160,true) : null;
    rate('booking-phone',$mobile,5);
    return tx(function () use ($rebookToken,$slot,$name,$kind,$person,$mobile,$email,$contact,$contactOther,$site,$project,$type,$typeOther,$nature,$natureOther,$notes,$poolData,$features,$facilities,$featureOther,$facilityOther) {
        $rescheduledFromId = null;
        $rescheduledFromForm = null;
        if ($rebookToken !== null) {
            $orig = one("SELECT id,received_at,status,rebook_token_used_at FROM requests WHERE rebook_token=? FOR UPDATE",[$rebookToken]);
            if (!$orig || $orig['status']!=='cancelled' || $orig['rebook_token_used_at']!==null ||
                one('SELECT id FROM requests WHERE rescheduled_from_id=? FOR UPDATE',[$orig['id']]))
                fail('This rebooking link is invalid or has already been used.',409);
            $rescheduledFromId = (int)$orig['id'];
            $rescheduledFromForm = form_no($orig);
        }
        $time = one('SELECT starts_at FROM slots WHERE id=? AND is_open=1 AND starts_at>NOW() FOR UPDATE',[$slot]);
        if (!$time || one('SELECT id FROM requests WHERE active_slot=?',[$slot])) fail('That appointment time is no longer available. Choose another time.',409);
        run("INSERT INTO requests(slot_id,status,rescheduled_from_id,client_name,client_kind,contact_person,mobile,email,contact_method,contact_other,site_area,project_name,project_type,project_other,nature,nature_other,notes) VALUES (?,'booked',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [$slot,$rescheduledFromId,$name,$kind,$person,$mobile,$email,$contact,$contactOther,$site,$project,$type,$typeOther,$nature,$natureOther,$notes]);
        $requestId = (int)db()->lastInsertId();
        if (array_filter($poolData,static fn($v)=>$v!==null)) run('INSERT INTO pool_details VALUES (?,?,?,?,?,?,?,?)',[$requestId,...$poolData]);
        foreach ($features as $v) run('INSERT INTO request_features VALUES (?,?,?)',[$requestId,$v,$v==='Other'?$featureOther:null]);
        foreach ($facilities as $v) run('INSERT INTO request_facilities VALUES (?,?,?)',[$requestId,$v,$v==='Other'?$facilityOther:null]);
        if ($rescheduledFromId !== null) {
            run('UPDATE requests SET rebook_token=NULL,rebook_token_used_at=NOW() WHERE id=?',[$rescheduledFromId]);
        }
        $request = one('SELECT * FROM requests WHERE id=?',[$requestId]) + $time;
        schedule_message($request,'confirmation');
        schedule_message($request,'appointment_reminder',$time['starts_at']);
        return [
            'id'=>(int)$request['id'],
            'received_at'=>$request['received_at'],
            'status'=>$request['status'],
            'starts_at'=>$time['starts_at'],
            'form_number'=>form_no($request),
            'rescheduled_from_id'=>$rescheduledFromId,
            'rescheduled_from_form'=>$rescheduledFromForm,
            'contact_method'=>$request['contact_method'],
        ];
    });
}
function request_list(array $filter,bool $extra=false): array {
    $sql = "SELECT r.*,s.starts_at,m.outcome,v.starts_at AS visit,p.status AS project_status FROM requests r JOIN slots s ON s.id=r.slot_id
        LEFT JOIN meetings m ON m.request_id=r.id LEFT JOIN site_visits v ON v.request_id=r.id LEFT JOIN projects p ON p.request_id=r.id
        WHERE r.status='booked' AND p.request_id IS NULL AND (m.outcome IS NULL OR m.outcome<>'inquiry')";
    $params = [];
    if (($filter['unmet']??false)===true) $sql.=' AND m.request_id IS NULL';
    if ($q = reference_search(field($filter,'q',100))) {
        $sql .= ' AND ('.reference_sql('r').' LIKE ? OR '.legacy_reference_sql('r').' LIKE ? OR r.client_name LIKE ?)';
        array_push($params,'%'.$q.'%','%'.$q.'%','%'.$q.'%');
    }
    if ($date = date_input($filter,'date',false,false)) { $sql .= ' AND r.received_at>=? AND r.received_at<DATE_ADD(?,INTERVAL 1 DAY)'; array_push($params,$date,$date); }
    if ($period = choice($filter,'period',['upcoming','past','today'],false)) {
        $sql .= match($period) {
            'today'=>' AND s.starts_at>=CURDATE() AND s.starts_at<DATE_ADD(CURDATE(),INTERVAL 1 DAY)',
            'upcoming'=>' AND s.starts_at>=NOW()', default=>' AND s.starts_at<NOW()'
        };
    }
    $page = max(1,min(10000,(int)($filter['page'] ?? 1)));
    $offset = 50*($page-1);
    return rows($sql.' ORDER BY '.($period==='upcoming'?'s.starts_at ASC':'r.received_at DESC').",r.id DESC LIMIT ".($extra?51:50)." OFFSET $offset",$params);
}
function history_list(array $filter,bool $extra=false): array {
    $sql = "SELECT r.*,s.starts_at,m.outcome,v.starts_at AS visit,p.status AS project_status,
        rebook.id AS rebooked_id,rebook.received_at AS rebooked_received_at
        FROM requests r JOIN slots s ON s.id=r.slot_id
        LEFT JOIN meetings m ON m.request_id=r.id
        LEFT JOIN site_visits v ON v.request_id=r.id
        LEFT JOIN projects p ON p.request_id=r.id
        LEFT JOIN requests rebook ON rebook.rescheduled_from_id=r.id
        WHERE (r.status='cancelled' OR m.outcome='inquiry' OR p.request_id IS NOT NULL)";
    $params = [];
    if ($q = reference_search(field($filter,'q',100))) {
        $sql .= ' AND ('.reference_sql('r').' LIKE ? OR '.legacy_reference_sql('r').' LIKE ? OR r.client_name LIKE ?)';
        array_push($params,'%'.$q.'%','%'.$q.'%','%'.$q.'%');
    }
    if ($date = date_input($filter,'date',false,false)) { $sql .= ' AND r.received_at>=? AND r.received_at<DATE_ADD(?,INTERVAL 1 DAY)'; array_push($params,$date,$date); }
    if ($outcome = choice($filter,'outcome',['cancelled','inquiry','project'],false)) {
        $sql .= match($outcome) {
            'cancelled'=>" AND r.status='cancelled'",
            'inquiry'=>" AND m.outcome='inquiry'",
            'project'=>' AND p.request_id IS NOT NULL',
        };
    }
    if ($period = choice($filter,'period',['upcoming','past','today'],false)) {
        $sql .= match($period) {
            'today'=>' AND s.starts_at>=CURDATE() AND s.starts_at<DATE_ADD(CURDATE(),INTERVAL 1 DAY)',
            'upcoming'=>' AND s.starts_at>=NOW()', default=>' AND s.starts_at<NOW()'
        };
    }
    $page = max(1,min(10000,(int)($filter['page'] ?? 1)));
    $offset = 50*($page-1);
    return rows($sql." ORDER BY r.received_at DESC,r.id DESC LIMIT ".($extra?51:50)." OFFSET $offset",$params);
}
function request_detail(int $id): array {
    $request = one('SELECT r.*,s.starts_at FROM requests r JOIN slots s ON s.id=r.slot_id WHERE r.id=?',[$id]);
    if (!$request) fail('Request not found.',404);
    $from = $request['rescheduled_from_id'] ? one('SELECT r.id,r.received_at,s.starts_at FROM requests r JOIN slots s ON s.id=r.slot_id WHERE r.id=?',[$request['rescheduled_from_id']]) : null;
    if ($from) $from['form_number'] = form_no($from);
    $to = one('SELECT r.id,r.received_at,r.status,s.starts_at FROM requests r JOIN slots s ON s.id=r.slot_id WHERE r.rescheduled_from_id=?',[$id]);
    if ($to) $to['form_number'] = form_no($to);
    return $request + ['form_number'=>form_no($request),'pool'=>one('SELECT * FROM pool_details WHERE request_id=?',[$id]),
        'features'=>rows('SELECT feature,other_detail FROM request_features WHERE request_id=? ORDER BY feature',[$id]),
        'facilities'=>rows('SELECT facility,other_detail FROM request_facilities WHERE request_id=? ORDER BY facility',[$id]),
        'meeting'=>one('SELECT m.*,v.starts_at AS visit FROM meetings m LEFT JOIN site_visits v ON v.request_id=m.request_id WHERE m.request_id=?',[$id]),
        'project'=>one('SELECT * FROM projects WHERE request_id=?',[$id]),
        'rescheduled_from'=>$from,'rebooked_to'=>$to];
}
function schedule_message(array $request, string $event, ?string $date = null): void {
    $due = new DateTimeImmutable();
    $expires = null;
    if ($date !== null) {
        $when = new DateTimeImmutable($date);
        $dayBefore=$when->modify('-1 day')->setTime(9,0);
        if ($dayBefore>$due) $due=$dayBefore;
        $expires = $when->setTime(0,0)->format('Y-m-d H:i:s');
    }
    $template = one('SELECT body FROM message_templates WHERE event=?',[$event])['body'];
    $body = strtr($template,[
        '{form}'=>form_no($request),
        '{appointment}'=>human_date($request['starts_at']),
        '{visit}'=>$date ? human_date($date) : '',
        '{reason}'=>(string)($request['cancellation_reason'] ?? ''),
        '{rebook_link}'=>!empty($request['rebook_token']) ? rebook_url($request['rebook_token']) : '',
    ]);
    if (mb_strlen($body)>1000) fail('The resulting message is too long. Shorten its template.');
    $occurrence=match($event) {
        'site_reminder'=>$date,
        'appointment_reminder'=>$request['starts_at'],
        default=>''
    };
    if ($event==='site_reminder')
        run("UPDATE messages SET status='cancelled',processed_at=NOW() WHERE request_id=? AND event=? AND occurrence<>? AND status='queued'",[$request['id'],$event,$occurrence]);
    run("INSERT INTO messages(request_id,event,occurrence,due_at,expires_at,channel,recipient,body) VALUES (?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE due_at=IF(status IN ('queued','cancelled'),VALUES(due_at),due_at),
        expires_at=IF(status IN ('queued','cancelled'),VALUES(expires_at),expires_at),
        body=IF(status IN ('queued','cancelled'),VALUES(body),body),
        status=IF(status='cancelled','queued',status)",
        [$request['id'],$event,$occurrence,$due->format('Y-m-d H:i:s'),$expires,str_contains($request['contact_method'],'Viber')?'viber':'sms',$request['mobile'],$body]);
}
// Never replace a queued notification while a worker is already delivering it.
function retire_appointment_messages(int $id): void {
    $messages=rows("SELECT status FROM messages WHERE request_id=? AND event IN
        ('confirmation','appointment_reminder') AND status IN ('queued','sending') FOR UPDATE",[$id]);
    if (in_array('sending',array_column($messages,'status'),true)) fail('A notification is being sent. Try again shortly.',409);
    run("UPDATE messages SET status='cancelled',processed_at=NOW() WHERE request_id=?
        AND event IN ('confirmation','appointment_reminder') AND status='queued'",[$id]);
}
function cancel_appointment(array $user,int $id,array $data): void {
    $reason=field($data,'reason',255,true);
    $slotAction=choice($data,'slot_action',['release','block'],false)??'release';
    tx(function () use ($user,$id,$reason,$slotAction,$data) {
        $current=one('SELECT slot_id FROM requests WHERE id=?',[$id]);
        if (!$current) fail('Request not found.',404);
        $old=(int)$current['slot_id'];
        if (isset($data['previous_slot']) && id($data['previous_slot'])!==$old) fail('Appointment changed. Refresh this page.',409);
        $slot=one('SELECT * FROM slots WHERE id=? FOR UPDATE',[$old]);
        $request=one('SELECT * FROM requests WHERE id=? FOR UPDATE',[$id]);
        if ((int)$request['slot_id']!==$old || $request['status']!=='booked' ||
            one('SELECT request_id FROM meetings WHERE request_id=? FOR UPDATE',[$id]))
            fail('Only booked appointments without a recorded meeting can be cancelled.',409);
        $request['starts_at']=$slot['starts_at'];
        retire_appointment_messages($id);
        $token=bin2hex(random_bytes(24));
        run("UPDATE requests SET status='cancelled',cancellation_reason=?,rebook_token=?,rebook_token_used_at=NULL WHERE id=?",[$reason,$token,$id]);
        if ($slotAction==='block') run('UPDATE slots SET is_open=0 WHERE id=?',[$old]);
        $request['status']='cancelled';
        $request['cancellation_reason']=$reason;
        $request['rebook_token']=$token;
        schedule_message($request,'cancelled');
        audit($user,'cancel appointment',form_no($request).' '.$request['starts_at'].($slotAction==='block'?' (slot blocked)':' (slot released)'));
    });
}
function save_slot(array $user, array $data, ?int $id): int {
    $open = choice($data,'is_open',['0','1']) === '1';
    $time = date_input($data,'starts_at',true);
    return tx(function () use ($user,$id,$open,$time) {
        if ($id) {
            $old = one('SELECT * FROM slots WHERE id=? FOR UPDATE',[$id]);
            if (!$old) fail('Slot not found.',404);
            if ($old['starts_at']!==$time && one('SELECT id FROM requests WHERE slot_id=? LIMIT 1',[$id])) fail('A requested slot keeps its original time. Close it and create a new slot.',409);
            if (one('SELECT id FROM requests WHERE active_slot=? FOR UPDATE',[$id]))
                fail('Manage this appointment from its request.',409);
            if ($time!==$old['starts_at'] && $time<=date('Y-m-d H:i:s')) fail('Choose a future time.');
            run('UPDATE slots SET starts_at=?,is_open=? WHERE id=?',[$time,(int)$open,$id]);
        } else {
            if ($time<=date('Y-m-d H:i:s')) fail('Choose a future time.');
            run('INSERT INTO slots(starts_at,is_open) VALUES (?,?)',[$time,(int)$open]);
            $id=(int)db()->lastInsertId();
        }
        audit($user,'save slot','Slot '.$id);
        return $id;
    });
}
function create_slot_series(array $user,array $data): int {
    $first=new DateTimeImmutable(date_input($data,'from'));
    $last=new DateTimeImmutable(date_input($data,'through'));
    if ($last<$first || $last>$first->modify('+30 days')) fail('Choose a date range of at most 31 days.');
    $days=options_input($data,'weekdays',['1','2','3','4','5','6','7']);
    $times=preg_split('/[\\s,]+/',field($data,'times',90,true),-1,PREG_SPLIT_NO_EMPTY);
    $times=array_values(array_unique($times));
    if (!$days || count($times)>8) fail('Choose weekdays and enter up to eight times.');
    foreach ($times as $time) {
        if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$time)) fail('Use 24-hour times such as 09:00 and 14:00.');
    }
    return tx(function () use ($user,$first,$last,$days,$times) {
        $now=date('Y-m-d H:i:s');
        $created=0;
        sort($times);
        for ($day=$first;$day<=$last;$day=$day->modify('+1 day')) {
            if (!in_array($day->format('N'),$days,true)) continue;
            foreach ($times as $time) {
                $start=$day->format('Y-m-d').' '.$time.':00';
                if ($start<=$now) continue;
                // A repeated series must leave existing slots and their open state alone.
                $created+=run('INSERT INTO slots(starts_at) VALUES (?) ON DUPLICATE KEY UPDATE id=id',[$start])->rowCount();
            }
        }
        if ($created) audit($user,'create slot series',$first->format('Y-m-d').' to '.$last->format('Y-m-d').' ('.$created.')');
        return $created;
    });
}
function record_meeting(array $user,int $id,array $data): void {
    $outcome = choice($data,'outcome',['proceed','inquiry']);
    $access = $outcome==='proceed' ? choice($data,'accessibility',ACCESS,false) : null;
    $address = $outcome==='proceed' ? field($data,'full_address',255) : null;
    $notes = field($data,'meeting_notes',3000);
    $needsVisit = ($data['needs_visit'] ?? '') === '1';
    $visit = $needsVisit && $outcome==='proceed' ? date_input($data,'visit',true) : null;
    $facilities=null;
    $facilityOther=null;
    if ($outcome==='proceed' && ($data['update_facilities']??'')==='1') {
        $facilities=options_input($data,'facilities',FACILITIES);
        if (in_array('None',$facilities,true) && count($facilities)>1) fail('Choose “None” by itself for existing facilities.');
        if (in_array('Other',$facilities,true)) $facilityOther=field($data,'facility_other',160,true);
    }
    tx(function () use ($user,$id,$outcome,$access,$address,$notes,$visit,$facilities,$facilityOther) {
        $locked = one('SELECT status FROM requests WHERE id=? FOR UPDATE',[$id]);
        if (!$locked || $locked['status'] !== 'booked') fail('Only booked appointments can record a meeting.',409);
        $request = request_detail($id);
        if (!empty($request['project']))
            fail('Meeting details are locked once a project has been created.',409);
        if (!$request['meeting']) {
            retire_appointment_messages($id);
        }
        if ($visit && ($request['project']['status']??null)==='completed' && $visit!==($request['meeting']['visit']??null))
            fail('A completed project cannot have a new site visit.',409);
        if ($request['project'] && $outcome==='inquiry') fail('This request already has a project.',409);
        $previousVisit=$request['meeting']['visit']??null;
        if ($previousVisit && $visit!==$previousVisit) {
            // Hold the old reminder row until this edit commits, or wait for a send already in flight.
            $reminder=one("SELECT status FROM messages WHERE request_id=? AND event='site_reminder'
                AND occurrence=? FOR UPDATE",[$id,$previousVisit]);
            if (($reminder['status']??null)==='sending') fail('The site visit reminder is being sent. Try again shortly.',409);
        }
        if ($visit && $visit!==$previousVisit) {
            if ($visit<=date('Y-m-d H:i:s')) fail('Choose a future site visit time.');
            if ($visit<=($request['meeting']['recorded_at']??date('Y-m-d H:i:s'))) fail('Choose a site visit time after the appointment.');
        }
        run('INSERT INTO meetings(request_id,outcome,accessibility,full_address,notes) VALUES (?,?,?,?,?)
            ON DUPLICATE KEY UPDATE outcome=VALUES(outcome),accessibility=VALUES(accessibility),full_address=VALUES(full_address),notes=VALUES(notes)',[$id,$outcome,$access,$address,$notes]);
        if ($facilities!==null) {
            run('DELETE FROM request_facilities WHERE request_id=?',[$id]);
            foreach ($facilities as $facility)
                run('INSERT INTO request_facilities VALUES (?,?,?)',[$id,$facility,$facility==='Other'?$facilityOther:null]);
        }
        if ($visit) {
            run('INSERT INTO site_visits VALUES (?,?) ON DUPLICATE KEY UPDATE starts_at=VALUES(starts_at)',[$id,$visit]);
            schedule_message($request,'site_reminder',$visit);
        } else {
            run('DELETE FROM site_visits WHERE request_id=?',[$id]);
            run("UPDATE messages SET status='cancelled' WHERE request_id=? AND event='site_reminder' AND status='queued'",[$id]);
        }
        audit($user,'save meeting',form_no($request));
    });
}
function save_project(array $user,int $id,array $data): void {
    $notes=field($data,'project_notes',3000);
    $cancelVisit=($data['cancel_visit']??'')==='1';
    $visitReason=$cancelVisit?field($data,'visit_reason',255,true):null;
    tx(function () use ($user,$id,$data,$notes,$visitReason) {
        if (!one('SELECT id FROM requests WHERE id=? FOR UPDATE',[$id])) fail('Request not found.',404);
        $request=request_detail($id);
        if ($request['status']!=='booked' || ($request['meeting']['outcome']??null)!=='proceed') fail('Record a proceeding meeting first.',409);
        $previous=$request['project']['status']??null;
        if ($previous==='completed') {
            if (isset($data['project_status']) && $data['project_status']!=='' && $data['project_status']!=='completed')
                fail('A completed project cannot change status.',409);
            if ((isset($data['started_on']) && $data['started_on']!=='' && $data['started_on']!==$request['project']['started_on']) ||
                (isset($data['completed_on']) && $data['completed_on']!=='' && $data['completed_on']!==$request['project']['completed_on']))
                fail('Dates on a completed project are locked. You can only update project notes.',409);
            if ($visitReason!==null) fail('There is no future site visit to cancel.',409);
            run('UPDATE projects SET notes=? WHERE request_id=?',[$notes,$id]);
            audit($user,'update project notes',form_no($request));
            return;
        }
        $status=choice($data,'project_status',['ongoing','completed']);
        if ($previous==='ongoing') {
            if (isset($data['started_on']) && $data['started_on']!=='' && $data['started_on']!==$request['project']['started_on'])
                fail('Start date cannot be changed once the project has been created.',409);
            $started=$request['project']['started_on'];
        } else {
            $started=date_input($data,'started_on');
            $meetingDay=substr($request['meeting']['recorded_at'],0,10);
            if ($started<$meetingDay)
                fail('Start date cannot be earlier than the recorded meeting day.');
        }
        $completed=$status==='completed'?date_input($data,'completed_on'):null;
        if ($completed && $completed<=$started) fail('Completion date must be after the start date.');
        $visit=$request['meeting']['visit']??null;
        if ($visitReason!==null) {
            if (!$visit || $previous!=='ongoing' || $visit<=date('Y-m-d H:i:s'))
                fail('There is no future site visit to cancel.',409);
            $reminder=one("SELECT status FROM messages WHERE request_id=? AND event='site_reminder' AND occurrence=? FOR UPDATE",[$id,$visit]);
            if (($reminder['status']??null)==='sending') fail('The site visit reminder is being sent. Try again shortly.',409);
            run('DELETE FROM site_visits WHERE request_id=?',[$id]);
            run("UPDATE messages SET status='cancelled',processed_at=NOW() WHERE request_id=? AND event='site_reminder' AND status='queued'",[$id]);
            // Keep the reason with the project and the original visit time in the audit trail.
            $notes=trim(($notes??'')."\n\nSite visit cancelled (".human_date($visit)." PHT) — ".$visitReason);
            if (mb_strlen($notes)>3000) fail('Leave room in the project notes for the visit cancellation.');
            audit($user,'cancel site visit',form_no($request).' '.$visit);
            $visit=null;
        }
        if ($completed && $visit && $completed<substr($visit,0,10))
            fail('Completion date cannot be earlier than the scheduled site visit ('.substr($visit,0,10).').');
        if ($status==='completed' && $visit) {
            $reminder=one("SELECT status FROM messages WHERE request_id=? AND event='site_reminder' AND occurrence=? FOR UPDATE",[$id,$visit]);
            if (($reminder['status']??null)==='sending') fail('The site visit reminder is being sent. Try again shortly.',409);
            run("UPDATE messages SET status='cancelled',processed_at=NOW() WHERE request_id=? AND event='site_reminder' AND status='queued'",[$id]);
        }
        if (!$previous && $status!=='ongoing') fail('A project starts as ongoing and can then be completed.',409);
        run('INSERT INTO projects(request_id,status,started_on,completed_on,notes) VALUES (?,?,?,?,?)
            ON DUPLICATE KEY UPDATE status=VALUES(status),started_on=VALUES(started_on),completed_on=VALUES(completed_on),notes=VALUES(notes)',[$id,$status,$started,$completed,$notes]);
        if ($previous!==$status) schedule_message($request,$status);
        audit($user,'save project',form_no($request));
    });
}
