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
        'Pending requests'=>one("SELECT COUNT(*) AS n FROM requests WHERE status='pending'")['n'],
        'Today’s appointments'=>one("SELECT COUNT(*) AS n FROM requests r JOIN slots s ON s.id=r.slot_id WHERE r.status='approved' AND s.starts_at>=CURDATE() AND s.starts_at<DATE_ADD(CURDATE(),INTERVAL 1 DAY)")['n'],
        'Ongoing projects'=>one("SELECT COUNT(*) AS n FROM projects WHERE status='ongoing'")['n'],
        'Requests converted to projects'=>one('SELECT COUNT(*) AS n FROM projects')['n'],
        'Inquiry only'=>one("SELECT COUNT(*) AS n FROM meetings WHERE outcome='inquiry'")['n'],
    ];
    admin_title('Operations / Philippine time','Dashboard');
    ?>
    <?php $routes=['requests&status=pending','requests&status=approved&period=today','projects&status=ongoing','projects','requests&status=inquiry']; ?>
    <nav class="metrics" aria-label="Operations overview">
      <?php foreach ($metrics as $label=>$n): ?>
        <a class="metric" href="admin.php?tab=<?= e(array_shift($routes)) ?>"><span><?= e($label) ?></span><strong><?= (int)$n ?></strong></a>
      <?php endforeach; ?>
      <a class="metric" href="admin.php?tab=slots"><span>Manage availability</span><strong aria-hidden="true">↗</strong></a>
    </nav>
    <section class="panel"><h2>Next appointments</h2><?php request_table(array_slice(request_list(['period'=>'upcoming','status'=>'approved','unmet'=>true]),0,8),false); ?></section>
    <?php
}
function request_table(array $list,bool $select): void {
    if (!$list) { echo '<p class="text-secondary mb-0">No requests match this view.</p>'; return; }
    ?>
    <div class="table-responsive"><table class="table align-middle">
      <thead><tr><?php if($select): ?><th scope="col">Print</th><?php endif; ?><th scope="col">Form number</th><th scope="col">Received</th><th scope="col">Client</th><th scope="col">Appointment</th><th scope="col">Status</th></tr></thead>
      <tbody><?php foreach ($list as $request): ?><tr>
        <?php if($select): ?><td><input class="form-check-input" type="checkbox" name="ids[]" value="<?= (int)$request['id'] ?>" aria-label="Select <?= e(form_no($request)) ?> for printing"></td><?php endif; ?>
        <td><a href="admin.php?tab=request&amp;id=<?= (int)$request['id'] ?><?= e(inbox_filters()) ?>"><?= e(form_no($request)) ?><br><small>View request</small></a></td>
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
    admin_title('Appointments / Inbox','Client requests');
    ?>
    <form class="panel filterbar mb-3" method="get">
      <input type="hidden" name="tab" value="requests">
      <?php input('Form number or client','q',$_GET['q']??''); input('Date received','date',$_GET['date']??'','date');
      select_field('Status','status',['pending','approved','declined','inquiry','cancelled','expired'],$_GET['status']??'');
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
    ?>
    <a class="back" href="admin.php?tab=requests<?= e(inbox_filters()) ?>">← Client requests</a>
    <?php admin_title('Client request / '.ucfirst($request['status']),$request['form_number']); ?>
    <div class="admin-actions mb-3">
      <?php badge($request['status']); if(($meeting['outcome']??null)==='inquiry') badge('inquiry'); ?>
      <a class="btn btn-outline-primary" href="admin.php?tab=print&amp;id=<?= $id ?><?= e(inbox_filters()) ?>">Print request</a>
      <?php if($request['status']==='pending'): ?>
      <form method="post" class="admin-actions"><?= csrf_input() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="decision">
        <?php if($request['starts_at']>date('Y-m-d H:i:s')): ?>
        <button class="btn btn-primary" data-confirm="Have you verified the client’s contact details and appointment time?" name="decision" value="approved">Approve</button><?php else: ?><p>This appointment time has passed.</p><?php endif; ?>
        <button class="btn btn-outline-danger" name="decision" value="declined" data-confirm="Decline this request and release its slot?">Decline</button>
      </form><?php endif; ?>
    </div>
    <?php if($request['status']==='approved' && !$meeting): ?>
      <nav class="admin-actions mb-3" aria-label="Request actions">
        <a class="btn btn-outline-primary" href="#appointment-actions">Manage appointment</a>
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
        <section class="panel"><h2>Cancellation reason</h2><?= e($request['cancellation_reason']) ?></section>
      <?php elseif($request['status']==='approved' && !$meeting): ?>
        <section class="panel" id="appointment-actions" tabindex="-1"><h2>Manage appointment</h2>
          <details><summary>Reschedule appointment</summary>
          <?php $open=array_column(availability(),'starts_at','id'); if($open): form_start('reschedule',$id); ?>
            <input type="hidden" name="previous_slot" value="<?= (int)$request['slot_id'] ?>">
            <?php select_field('New appointment (PHT)','slot_id',array_map('human_date',$open),'',true); ?>
            <button class="btn btn-primary" data-confirm="Move this booking and notify the client?">Confirm new time</button>
          </form><?php else: ?><a href="?tab=slots#slot-editor">Create an available slot</a><?php endif; ?>
          </details>
          <details><summary>Cancel appointment</summary>
            <?php form_start('cancel',$id); ?>
            <input type="hidden" name="previous_slot" value="<?= (int)$request['slot_id'] ?>">
            <?php textarea('Reason for cancellation (staff only)','reason','',255,true); ?>
            <button class="btn btn-outline-danger" data-confirm="Cancel this appointment, release its slot and notify the client?">Confirm cancellation</button>
          </form></details>
        </section>
      <?php endif; ?>
      </div>
      <?php if($request['status']==='approved'): ?>
      <div class="stack">
        <section class="panel" id="meeting" tabindex="-1"><h2>Meeting outcome</h2>
          <?php if (($project['status']??null)==='ongoing'): ?>
            <p>Meeting details are read-only while this project is ongoing.</p>
            <?php facts(['Outcome'=>'Wants to proceed','Site accessibility'=>$meeting['accessibility'],
              'Full site address'=>$meeting['full_address'],'Meeting notes'=>$meeting['notes'],
              'Site visit'=>$meeting['visit']?human_date($meeting['visit']).' PHT':'Not scheduled']); ?>
          <?php else: form_start('meeting',$id);
          if (!$meeting && $request['starts_at']>date('Y-m-d H:i:s')): ?>
            <label><input type="checkbox" name="met_early" value="1" required> The meeting took place early. Stop appointment reminders.</label>
          <?php endif;
          select_field('Outcome','outcome',$project?['proceed'=>'Wants to proceed']:['proceed'=>'Wants to proceed','inquiry'=>'Inquiry only'],$meeting['outcome']??'',true);
          select_field('Site accessibility','accessibility',ACCESS,$meeting['accessibility']??'');
          input('Full site address','full_address',$meeting['full_address']??'','text',false,255);
          textarea('Meeting notes','meeting_notes',$meeting['notes']??''); ?>
          <input type="hidden" name="update_facilities" value="1">
          <?php check_group('Confirm existing facilities','facilities',FACILITIES,['facilities'=>array_column($request['facilities'],'facility')]); ?>
          <div data-other="facilities[]"><?php input('Other existing facilities','facility_other',array_column($request['facilities'],'other_detail','facility')['Other']??''); ?></div>
          <?php if (($project['status']??null)!=='completed' || !empty($meeting['visit'])): ?>
          <div data-visit>
          <label><input type="checkbox" class="form-check-input" name="needs_visit"  value="1"<?= !empty($meeting['visit'])?' checked':'' ?>> Site visit needed</label>
          <div data-condition="needs_visit" data-equals="1"><?php input('Agreed site visit date and time','visit',local_time($meeting['visit']??null),'datetime-local'); ?></div>
          </div><?php endif; button('Save meeting'); ?></form><?php endif; ?>
        </section>
        <?php if(($meeting['outcome']??null)==='proceed'): ?>
        <section class="panel" id="project" tabindex="-1"><h2><?= $project?'Update project':'Create pool project' ?></h2>
          <?php form_start('project',$id);
          select_field('Project status','project_status',($project['status']??null)==='completed'?['completed']:($project?['ongoing','completed']:['ongoing']),$project['status']??'ongoing',true);
          input('Start date','started_on',$project['started_on']??date('Y-m-d'),'date',true); ?>
          <div data-condition="project_status" data-equals="completed"><?php input('Completion date','completed_on',$project['completed_on']??'','date'); ?></div>
          <?php textarea('Project notes','project_notes',$project['notes']??''); ?>
          <?php if (($project['status']??null)==='ongoing' && ($meeting['visit']??'')>date('Y-m-d H:i:s')): ?>
            <label><input name="cancel_visit" type="checkbox" value="1" class="form-check-input"> Cancel the scheduled site visit</label>
            <div data-condition="cancel_visit" data-equals="1">
              <?php textarea('Reason for cancelling the visit','visit_reason','',255); ?>
            </div>
          <?php endif; button('Save project'); ?></form>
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
    <div class="admin-actions p-3 no-print"><a href="admin.php?tab=requests<?= e(inbox_filters()) ?>">← Client requests</a><button class="btn btn-primary" type="button" data-print>Print / Save as PDF</button></div>
    <?php foreach($requests as $request): ?>
      <article class="print-sheet">
        <header><img src="assets/print-brand.png" alt="Prime Peninsula Supply and Services Corp.">
          <h1>Client Request Form (CRF)</h1>
          <div><?= e($company['contact']['description']??'') ?> · <?= e($company['email']['description']??'') ?></div>
        </header>
        <?php facts(['Form number'=>$request['form_number'],'Date received'=>human_date($request['received_at']),'Appointment'=>human_date($request['starts_at']).' PHT','Status'=>ucfirst($request['status'])]); ?>
        <h2>Client and project information</h2><?php request_facts($request); ?>
        <?php if($m=$request['meeting']): ?>
          <h2>Site and meeting information</h2>
          <?php facts(['Outcome'=>$m['outcome']==='proceed'?'Wants to proceed':'Inquiry only','Site accessibility'=>$m['accessibility'],
            'Full site address'=>$m['full_address'],'Site inspection'=>$m['visit']?human_date($m['visit']).' PHT':'Not scheduled','Notes'=>$m['notes']]); ?>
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
    if($q) { $q=reference_search($q); $sql.=" AND (r.project_name LIKE ? OR r.client_name LIKE ? OR CONCAT('CRF-',YEAR(r.received_at),'-',LPAD(r.id,GREATEST(4,LENGTH(r.id)),'0')) LIKE ?)"; $params=[...$params,...array_fill(0,3,'%'.$q.'%')]; }
    $list=rows($sql.' ORDER BY p.started_on DESC,p.request_id DESC LIMIT 51 OFFSET '.page_offset(),$params);
    admin_title('Operations / Tracking','Pool projects');
    ?>
    <form class="panel filterbar mb-3" method="get"><input type="hidden" name="tab" value="projects">
    <?php input('Project, form number or client','q',$_GET['q']??''); input('Start date','date',$date,'date'); select_field('Status','status',['ongoing','completed'],$status); button('Filter'); ?><a class="btn btn-outline-secondary" href="?tab=projects">Clear</a></form>
    <section class="panel table-responsive"><table class="table"><thead><tr><th scope="col">Project</th><th scope="col">Client</th><th scope="col">Start</th><th scope="col">Status</th><th scope="col">Form number</th></tr></thead><tbody>
    <?php foreach(array_slice($list,0,50) as $p): ?><tr><td><?= e($p['project_name']) ?><br><small><?= e($p['project_type']) ?></small></td><td><?= e($p['client_name']) ?></td>
    <td><?= e($p['started_on']) ?></td><td><?php badge($p['status']); ?></td><td><a href="admin.php?tab=request&amp;id=<?= (int)$p['id'] ?>#project"><?= e(form_no($p)) ?><br>View project</a></td></tr><?php endforeach; ?>
    </tbody></table><?php if(!$list): ?><p>No projects match this view.</p><?php endif; pagination(count($list)>50); ?></section>
    <?php
}
require __DIR__.'/admin-content-views.php';
require __DIR__.'/admin-schedule-views.php';
