<?php
declare(strict_types=1);
function page_offset(): int {
    return 50*(max(1,min(10000,(int)($_GET['page']??1)))-1);
}
function pagination(bool $more): void {
    $page=1+intdiv(page_offset(),50);
    if (!$more && $page===1) return;
    echo '<nav class="admin-actions my-3" aria-label="Pages">';
    foreach ([$page-1=>'← Previous',$page+1=>'Next →'] as $number=>$label) {
        if ($number<1 || ($number>$page && !$more)) continue;
        echo '<a href="?'.e(http_build_query(array_replace($_GET,['page'=>$number]))).'">'.$label.'</a>';
    }
    echo '</nav>';
}
function admin_title(string $section,string $title): void {
    echo '<p class="page-context">'.e($section).'</p><h1>'.e($title).'</h1>';
}
function dashboard(): void {
    $metrics=[
        'Booked appointments'=>one("SELECT COUNT(*) AS n FROM requests r LEFT JOIN meetings m ON m.request_id=r.id LEFT JOIN projects p ON p.request_id=r.id WHERE r.status='booked' AND p.request_id IS NULL AND (m.outcome IS NULL OR m.outcome<>'inquiry')")['n'],
        'Today’s appointments'=>one("SELECT COUNT(*) AS n FROM requests r JOIN slots s ON s.id=r.slot_id LEFT JOIN meetings m ON m.request_id=r.id LEFT JOIN projects p ON p.request_id=r.id WHERE r.status='booked' AND p.request_id IS NULL AND (m.outcome IS NULL OR m.outcome<>'inquiry') AND s.starts_at>=CURDATE() AND s.starts_at<DATE_ADD(CURDATE(),INTERVAL 1 DAY)")['n'],
        'Ongoing projects'=>one("SELECT COUNT(*) AS n FROM projects WHERE status='ongoing'")['n'],
        'Requests converted to projects'=>one('SELECT COUNT(*) AS n FROM projects')['n'],
        'Inquiry only'=>one("SELECT COUNT(*) AS n FROM meetings WHERE outcome='inquiry'")['n'],
    ];
    admin_title('Operations / Philippine time','Dashboard');
    ?>
    <?php $routes=['requests','requests&period=today','projects&status=ongoing','projects','history&outcome=inquiry']; ?>
    <nav class="metrics" aria-label="Operations overview">
      <?php foreach ($metrics as $label=>$n): ?>
        <a class="metric" href="admin.php?tab=<?= e(array_shift($routes)) ?>"><span><?= e($label) ?></span><strong><?= (int)$n ?></strong></a>
      <?php endforeach; ?>
      <a class="metric" href="admin.php?tab=slots"><span>Manage availability</span><strong aria-hidden="true">↗</strong></a>
    </nav>
    <section class="panel"><h2>Next appointments</h2><?php request_table(array_slice(request_list(['period'=>'upcoming','unmet'=>true]),0,8),false); ?></section>
    <?php
}
function request_table(array $list,bool $select): void {
    if (!$list) { echo '<p class="text-secondary mb-0">No appointments match this view.</p>'; return; }
    ?>
    <div class="table-responsive"><table class="table align-middle">
      <thead><tr><?php if($select): ?><th scope="col">Print</th><?php endif; ?><th scope="col">Reference code</th><th scope="col">Received</th><th scope="col">Client</th><th scope="col">Appointment</th><th scope="col">Status</th></tr></thead>
      <tbody><?php foreach ($list as $request): ?><tr>
        <?php if($select): ?><td><input class="form-check-input" type="checkbox" name="ids[]" value="<?= (int)$request['id'] ?>" aria-label="Select <?= e(form_no($request)) ?> for printing"></td><?php endif; ?>
        <td><a href="admin.php?tab=request&amp;id=<?= (int)$request['id'] ?><?= e(inbox_filters()) ?>"><?= e(form_no($request)) ?><br><small>View appointment</small></a></td>
        <td><?= e(human_date($request['received_at'])) ?></td><td><?= e($request['client_name']) ?><br><small><?= e($request['mobile']) ?></small></td>
        <td><?= e(human_date($request['starts_at'])) ?></td><td><?php badge($request['status']); if($request['outcome']==='inquiry') badge('inquiry'); ?></td>
      </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php
}
function requests_screen(): void {
    $list=request_list($_GET,true);
    $more=count($list)>50;
    $list=array_slice($list,0,50);
    admin_title('Appointments / Philippine time','Manage Appointments');
    ?>
    <form class="panel filterbar mb-3" method="get">
      <input type="hidden" name="tab" value="requests">
      <?php input('Reference code or client','q',$_GET['q']??''); input('Date received','date',$_GET['date']??'','date');
      select_field('Appointment time','period',['today','upcoming','past'],$_GET['period']??''); button('Filter'); ?>
      <a class="btn btn-outline-secondary" href="admin.php?tab=requests">Clear</a>
    </form>
    <section class="panel">
      <?php if($list): ?><form method="post" action="admin.php?tab=print<?= e(inbox_filters()) ?>"><?= csrf_input() ?><input type="hidden" name="action" value="print">
        <div class="admin-actions mb-3" data-batch>
          <button hidden type="button" class="btn btn-link" data-all>Select page</button>
          <button hidden type="button" class="btn btn-link" data-none>Clear selection</button>
          <?php button('Print selected forms','btn-outline-primary'); ?>
        </div>
        <?php request_table($list,true); ?>
      </form><?php else: request_table([],false); endif; ?>
      <?php pagination($more); ?>
    </section>
    <?php
}
function history_filters(): string {
    $filters=array_intersect_key($_GET,array_flip(['q','date','period','outcome','page']));
    return $filters?'&'.http_build_query($filters):'';
}
function history_screen(): void {
    $list=history_list($_GET,true);
    $more=count($list)>50;
    $list=array_slice($list,0,50);
    admin_title('Appointments / Archive','Appointment History');
    ?>
    <form class="panel filterbar mb-3" method="get">
      <input type="hidden" name="tab" value="history">
      <?php input('Reference code or client','q',$_GET['q']??''); input('Date received','date',$_GET['date']??'','date');
      select_field('Outcome','outcome',['cancelled'=>'Cancelled','inquiry'=>'Inquiry only','project'=>'Converted to project'],$_GET['outcome']??'');
      select_field('Appointment time','period',['today','upcoming','past'],$_GET['period']??''); button('Filter'); ?>
      <a class="btn btn-outline-secondary" href="admin.php?tab=history">Clear</a>
    </form>
    <section class="panel">
      <?php if($list): ?><form method="post" action="admin.php?tab=print&amp;from=history<?= e(history_filters()) ?>"><?= csrf_input() ?><input type="hidden" name="action" value="print">
        <div class="admin-actions mb-3" data-batch>
          <button hidden type="button" class="btn btn-link" data-all>Select page</button>
          <button hidden type="button" class="btn btn-link" data-none>Clear selection</button>
          <?php button('Print selected forms','btn-outline-primary'); ?>
        </div>
        <div class="table-responsive"><table class="table align-middle">
          <thead><tr><th scope="col">Print</th><th scope="col">Reference code</th><th scope="col">Received</th><th scope="col">Client</th><th scope="col">Appointment</th><th scope="col">Outcome</th></tr></thead>
          <tbody><?php foreach ($list as $request): ?><tr>
            <td><input class="form-check-input" type="checkbox" name="ids[]" value="<?= (int)$request['id'] ?>" aria-label="Select <?= e(form_no($request)) ?> for printing"></td>
            <td><a href="admin.php?tab=request&amp;id=<?= (int)$request['id'] ?>&amp;from=history<?= e(history_filters()) ?>"><?= e(form_no($request)) ?><br><small>View record</small></a></td>
            <td><?= e(human_date($request['received_at'])) ?></td>
            <td><?= e($request['client_name']) ?><br><small><?= e($request['mobile']) ?></small></td>
            <td><?= e(human_date($request['starts_at'])) ?></td>
            <td>
              <?php if ($request['status']==='cancelled'):
                badge('cancelled');
                if ($request['rebooked_id']): ?><br><small>Rebooked as <?= e(form_no(['id'=>$request['rebooked_id'],'received_at'=>$request['rebooked_received_at']])) ?></small>
                <?php elseif (!empty($request['rebook_token'])): ?><br><small>Rebooking link active</small>
                <?php endif;
              elseif ($request['project_status']):
                badge($request['project_status']); ?><br><small>Converted to project</small>
              <?php elseif ($request['outcome']==='inquiry'):
                badge('inquiry'); ?><br><small>Inquiry only</small>
              <?php else:
                badge($request['status']);
              endif; ?>
            </td>
          </tr><?php endforeach; ?></tbody>
        </table></div>
      </form><?php else: ?><p class="text-secondary mb-0">No closed appointments match this view.</p><?php endif; ?>
      <?php pagination($more); ?>
    </section>
    <?php
}
function local_time(?string $value): string { return $value ? date('Y-m-d\TH:i',strtotime($value)) : ''; }
function facts(array $fields): void {
    echo '<dl class="facts">';
    foreach($fields as $label=>$value) echo '<dt>'.e($label).'</dt><dd>'.e($value===null || $value===''?'—':$value).'</dd>';
    echo '</dl>';
}
function chosen(string $value,?string $other): string { return $other ? "$value — $other" : $value; }
function chosen_list(array $items,string $key): string {
    return implode(', ',array_map(static fn($item)=>chosen($item[$key],$item['other_detail']),$items));
}
function request_facts(array $request): void {
    facts(['Client'=>$request['client_name'],'Client type'=>ucfirst($request['client_kind']),'Contact person'=>$request['contact_person'],
      'Mobile'=>$request['mobile'],'Email'=>$request['email'],'Contact method'=>chosen($request['contact_method'],$request['contact_other']),
      'Site city or area'=>$request['site_area'],'Project name'=>$request['project_name'],'Project type'=>chosen($request['project_type'],$request['project_other']),
      'Nature of request'=>chosen($request['nature'],$request['nature_other']),'Project note'=>$request['notes']]);
    if ($request['pool']||$request['features']||$request['facilities']) {
        $p=$request['pool']??[];
        echo '<h2>Pool and site details</h2>';
        facts(['Pool type'=>chosen($p['pool_type']??'',$p['type_other']??null),'Pool shape'=>chosen($p['shape']??'',$p['shape_other']??null),
           'Length (m)'=>$p['length_m']??null,'Width (m)'=>$p['width_m']??null,'Depth (m)'=>$p['depth_m']??null,
           'Pool features'=>chosen_list($request['features'],'feature'),'Existing facilities'=>chosen_list($request['facilities'],'facility')]);
    }
}
function inbox_filters(): string {
    $filters=array_intersect_key($_GET,array_flip(['q','date','period','status','page']));
    return $filters?'&'.http_build_query($filters):'';
}
function request_screen(int $id): void {
    $request=request_detail($id);$meeting=$request['meeting']??[];$project=$request['project']??[];
    $fromHistory=($_GET['from']??'')==='history' || (!$project && ($request['status']==='cancelled' || ($meeting['outcome']??null)==='inquiry'));
    ?>
    <?php if ($fromHistory): ?>
      <a class="back" href="admin.php?tab=history<?= e(history_filters()) ?>">← Appointment History</a>
      <?php admin_title($project?'Pool project / '.ucfirst($project['status']):'History / '.(($meeting['outcome']??null)==='inquiry'?'Inquiry only':ucfirst($request['status'])),$request['form_number']); ?>
    <?php elseif ($project): ?>
      <a class="back" href="admin.php?tab=projects">← Pool projects</a>
      <?php admin_title('Pool project / '.ucfirst($project['status']),$request['form_number']); ?>
    <?php else: ?>
      <a class="back" href="admin.php?tab=requests<?= e(inbox_filters()) ?>">← Manage Appointments</a>
      <?php admin_title('Appointment / '.ucfirst($request['status']),$request['form_number']); ?>
    <?php endif; ?>
    <div class="admin-actions mb-3">
      <?php badge($project?$project['status']:$request['status']); if(($meeting['outcome']??null)==='inquiry') badge('inquiry'); ?>
      <a class="btn btn-outline-primary" href="admin.php?tab=print&amp;id=<?= $id ?><?= e(inbox_filters()) ?>">Print request</a>
      <?php if (!empty($request['rescheduled_from'])): ?>
        <a class="btn btn-outline-secondary" href="admin.php?tab=request&amp;id=<?= (int)$request['rescheduled_from']['id'] ?>">Rebooked from <?= e($request['rescheduled_from']['form_number']) ?></a>
      <?php endif; ?>
      <?php if (!empty($request['rebooked_to'])): ?>
        <a class="btn btn-outline-secondary" href="admin.php?tab=request&amp;id=<?= (int)$request['rebooked_to']['id'] ?>">Rebooked as <?= e($request['rebooked_to']['form_number']) ?></a>
      <?php endif; ?>
    </div>
    <?php if($request['status']==='booked' && !$meeting): ?>
      <nav class="admin-actions mb-3" aria-label="Appointment actions">
        <a class="btn btn-outline-primary" href="#appointment-actions">Emergency cancel</a>
        <a class="btn btn-outline-primary" href="#meeting">Record meeting</a>
      </nav>
    <?php endif; ?>
    <div class="split">
      <div class="stack">
      <section class="panel"><h2>Client and project</h2>
        <?php facts(['Received'=>human_date($request['received_at']),'Appointment'=>human_date($request['starts_at']).' PHT']); ?>
        <div class="admin-actions mb-3">
          <?php if (preg_match('/^\\+639[0-9]{9}$/D',$request['mobile'])): ?>
            <a class="btn btn-outline-primary" href="tel:<?= e($request['mobile']) ?>">Call client</a>
          <?php endif; ?>
          <?php if (filter_var($request['email']??'',FILTER_VALIDATE_EMAIL)): ?>
            <a class="btn btn-outline-primary" href="mailto:<?= e($request['email']) ?>">Email client</a>
          <?php endif; ?>
        </div>
        <?php request_facts($request); ?>
      </section>
      <?php if($request['status']==='cancelled'): ?>
        <section class="panel"><h2>Cancellation &amp; rebooking</h2>
          <?php facts(['Cancellation reason'=>$request['cancellation_reason']]); ?>
          <?php if (!empty($request['rebooked_to'])): ?>
            <p class="mt-3 mb-0">Client rebooked as <a href="admin.php?tab=request&amp;id=<?= (int)$request['rebooked_to']['id'] ?>"><strong><?= e($request['rebooked_to']['form_number']) ?></strong></a> (<?= e(human_date($request['rebooked_to']['starts_at'])) ?> PHT) <?php badge($request['rebooked_to']['status']); ?></p>
          <?php elseif (!empty($request['rebook_token'])): $link=rebook_url($request['rebook_token']); ?>
            <p class="mt-3 mb-2"><strong>One-time rebooking link (active):</strong><br><a href="<?= e($link) ?>" target="_blank" rel="noopener noreferrer"><?= e($link) ?></a></p>
            <button hidden type="button" class="btn btn-sm btn-outline-primary" data-copy="<?= e($link) ?>">Copy rebooking link</button>
          <?php else: ?>
            <p class="mt-3 mb-0 text-secondary">No active rebooking link.</p>
          <?php endif; ?>
        </section>
      <?php elseif($request['status']==='booked' && !$meeting): ?>
        <section class="panel" id="appointment-actions" tabindex="-1"><h2>Emergency cancellation</h2>
          <p class="small text-secondary">Cancelling generates a one-time rebooking link and queues an SMS/Viber message with the cancellation reason so the client can pick a new date and time.</p>
          <?php form_start('cancel',$id); ?>
            <input type="hidden" name="previous_slot" value="<?= (int)$request['slot_id'] ?>">
            <?php textarea('Cancellation reason (sent to client)','reason','',255,true);
            select_field('Time slot action','slot_action',['release'=>'Release slot (make available again)','block'=>'Block slot (close so no one else books it)'],'release',true); ?>
            <button class="btn btn-outline-danger" data-confirm="Cancel this appointment and send a one-time rebooking link to the client?">Cancel booking &amp; send rebooking link</button>
          </form>
        </section>
      <?php endif; ?>
      </div>
      <?php if($request['status']==='booked'): ?>
      <div class="stack">
        <section class="panel" id="meeting" tabindex="-1"><h2>Meeting outcome</h2>
          <?php if ($project): ?>
            <p class="small text-secondary"><?= $project['status']==='completed'?'Meeting details are locked for completed projects.':'Meeting details are read-only while this project is ongoing.' ?></p>
            <?php facts(['Outcome'=>'Wants to proceed','Site accessibility'=>$meeting['accessibility'],
              'Full site address'=>$meeting['full_address'],'Meeting notes'=>$meeting['notes'],
              'Site visit'=>$meeting['visit']?human_date($meeting['visit']).' PHT':'Not scheduled']); ?>
          <?php else: form_start('meeting',$id);
          select_field('Outcome','outcome',['proceed'=>'Wants to proceed','inquiry'=>'Inquiry only'],$meeting['outcome']??'',true);
          textarea('Meeting notes (optional)','meeting_notes',$meeting['notes']??''); ?>
          <div class="stack" data-proceed-only>
            <?php select_field('Site accessibility','accessibility',ACCESS,$meeting['accessibility']??'');
            input('Full site address','full_address',$meeting['full_address']??'','text',false,255); ?>
            <input type="hidden" name="update_facilities" value="1">
            <?php check_group('Confirm existing facilities','facilities',FACILITIES,['facilities'=>array_column($request['facilities'],'facility')]); ?>
            <div data-other="facilities[]"><?php input('Other existing facilities','facility_other',array_column($request['facilities'],'other_detail','facility')['Other']??''); ?></div>
            <label><input type="checkbox" class="form-check-input" name="needs_visit" value="1"<?= !empty($meeting['visit'])?' checked':'' ?>> Site visit needed</label>
            <div data-condition="needs_visit" data-equals="1"><?php input('Agreed site visit date and time','visit',local_time($meeting['visit']??null),'datetime-local'); ?></div>
          </div><?php button('Save meeting'); ?></form><?php endif; ?>
        </section>
        <?php if(($meeting['outcome']??null)==='proceed'): ?>
        <section class="panel" id="project" tabindex="-1">
          <?php if (($project['status']??null)==='completed'): ?>
            <h2>Completed project</h2>
            <?php facts(['Status'=>'Completed','Start date'=>$project['started_on'],'Completion date'=>$project['completed_on']]); ?>
            <p class="small text-secondary mt-3">Status and dates are locked. You can still update post-completion or handover notes.</p>
            <?php form_start('project',$id);
            textarea('Project notes (post-completion / handover)','project_notes',$project['notes']??'');
            button('Save notes'); ?></form>
          <?php else:
            $meetingDay=substr($meeting['recorded_at'],0,10);
            $startDefault=$project?$project['started_on']:$meetingDay;
            $afterStart=(new DateTimeImmutable($startDefault))->modify('+1 day')->format('Y-m-d');
            $visitDay=!empty($meeting['visit'])?substr($meeting['visit'],0,10):'';
            $completeMin=$visitDay!==''?max($afterStart,$visitDay):$afterStart;
            ?>
            <h2><?= $project?'Update project':'Create pool project' ?></h2>
            <?php if ($project): facts(['Start date'=>$project['started_on']]); endif; ?>
            <?php form_start('project',$id);
            select_field('Project status','project_status',$project?['ongoing','completed']:['ongoing'],$project['status']??'ongoing',true);
            if (!$project):
              input('Start date','started_on',$startDefault,'date',true,10,'',$meetingDay); ?>
              <p class="small text-secondary mb-0">Start date must be on or after the meeting day (<?= e($meetingDay) ?>). Once saved, the start date is locked.</p>
            <?php else: ?>
              <div data-condition="project_status" data-equals="completed"><?php input('Completion date','completed_on',$project['completed_on']??$completeMin,'date',false,10,'',$completeMin); ?></div>
              <p class="small text-secondary mb-0">Completion date must be after the start date (<?= e($project['started_on']) ?>)<?= $visitDay!==''?' and on or after the scheduled site visit ('.e($visitDay).')':'' ?>.</p>
            <?php endif; ?>
            <?php textarea('Project notes','project_notes',$project['notes']??''); ?>
            <?php if (($project['status']??null)==='ongoing' && ($meeting['visit']??'')>date('Y-m-d H:i:s')): ?>
              <label><input name="cancel_visit" type="checkbox" value="1" class="form-check-input"> Cancel the scheduled site visit</label>
              <div data-condition="cancel_visit" data-equals="1">
                <?php textarea('Reason for cancelling the visit','visit_reason','',255); ?>
              </div>
            <?php endif; button('Save project'); ?></form>
          <?php endif; ?>
        </section>
        <?php endif; ?>
      </div><?php endif; ?>
    </div>
    <?php
}
function render_print(array $requests,array $company): void {
    page_start('Print Client Request Form','admin');
    ?>
    <main id="main">
    <div class="admin-actions p-3 no-print">
      <?php if (($_GET['from']??'')==='history'): ?>
        <a href="admin.php?tab=history<?= e(history_filters()) ?>">← Appointment History</a>
      <?php else: ?>
        <a href="admin.php?tab=requests<?= e(inbox_filters()) ?>">← Manage Appointments</a>
      <?php endif; ?>
      <button class="btn btn-primary" type="button" data-print>Print / Save as PDF</button>
    </div>
    <?php foreach($requests as $request): ?>
      <article class="print-sheet">
        <header><img src="assets/print-brand.png" alt="Prime Peninsula Supply and Services Corp.">
          <h1>Client Request Form (CRF)</h1>
          <div><?= e($company['contact']['description']??'') ?> · <?= e($company['email']['description']??'') ?></div>
        </header>
        <?php $meta=['Reference code'=>$request['form_number'],'Date received'=>human_date($request['received_at']),'Appointment'=>human_date($request['starts_at']).' PHT','Status'=>ucfirst($request['status'])];
        if (!empty($request['rescheduled_from'])) $meta['Rebooked from']=$request['rescheduled_from']['form_number'];
        facts($meta); ?>
        <h2>Client and project information</h2><?php request_facts($request); ?>
        <?php if($m=$request['meeting']): ?>
          <h2>Site and meeting information</h2>
          <?php if ($m['outcome']==='inquiry'):
            facts(['Outcome'=>'Inquiry only','Notes'=>$m['notes']]);
          else:
            facts(['Outcome'=>'Wants to proceed','Site accessibility'=>$m['accessibility'],
              'Full site address'=>$m['full_address'],'Site inspection'=>$m['visit']?human_date($m['visit']).' PHT':'Not scheduled','Notes'=>$m['notes']]);
          endif; ?>
        <?php endif; ?>
        <?php if($p=$request['project']): ?>
          <h2>Pool project</h2>
          <?php facts(['Status'=>ucfirst($p['status']),'Start date'=>$p['started_on'],'Completion date'=>$p['completed_on'],'Project notes'=>$p['notes']]); ?>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
    </main>
    <?php page_end();
}
function projects_screen(): void {
    $status=choice($_GET,'status',['ongoing','completed'],false);$q=field($_GET,'q',100);
    $sql='SELECT p.*,r.id,r.received_at,r.project_name,r.client_name,r.project_type FROM projects p JOIN requests r ON r.id=p.request_id WHERE 1=1';
    $params=[];
    $date=date_input($_GET,'date',false,false);
    if($date) { $sql.=' AND p.started_on=?'; $params[]=$date; }
    if($status) { $sql.=' AND p.status=?'; $params[]=$status; }
    if($q) { $q=reference_search($q); $sql.=" AND (r.project_name LIKE ? OR r.client_name LIKE ? OR CONCAT('PSA-',YEAR(r.received_at),'-',LPAD(r.id,GREATEST(4,LENGTH(r.id)),'0')) LIKE ?)"; $params=[...$params,...array_fill(0,3,'%'.$q.'%')]; }
    $list=rows($sql.' ORDER BY p.started_on DESC,p.request_id DESC LIMIT 51 OFFSET '.page_offset(),$params);
    admin_title('Operations / Tracking','Pool projects');
    ?>
    <form class="panel filterbar mb-3" method="get"><input type="hidden" name="tab" value="projects">
    <?php input('Project, reference code or client','q',$_GET['q']??''); input('Start date','date',$date,'date'); select_field('Status','status',['ongoing','completed'],$status); button('Filter'); ?><a class="btn btn-outline-secondary" href="?tab=projects">Clear</a></form>
    <section class="panel table-responsive"><table class="table"><thead><tr><th scope="col">Project</th><th scope="col">Client</th><th scope="col">Start</th><th scope="col">Completed</th><th scope="col">Status</th><th scope="col">Reference code</th></tr></thead><tbody>
    <?php foreach(array_slice($list,0,50) as $p): ?><tr><td><?= e($p['project_name']) ?><br><small><?= e($p['project_type']) ?></small></td><td><?= e($p['client_name']) ?></td>
    <td><?= e($p['started_on']) ?></td><td><?= e($p['completed_on']??'—') ?></td><td><?php badge($p['status']); ?></td><td><a href="admin.php?tab=request&amp;id=<?= (int)$p['id'] ?>#project"><?= e(form_no($p)) ?><br>View project</a></td></tr><?php endforeach; ?>
    </tbody></table><?php if(!$list): ?><p>No projects match this view.</p><?php endif; pagination(count($list)>50); ?></section>
    <?php
}
require __DIR__.'/admin-content-views.php';
require __DIR__.'/admin-schedule-views.php';
