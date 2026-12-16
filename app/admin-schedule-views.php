<?php
declare(strict_types=1);

function slots_url(array $filters=[]): string {
    return 'admin.php?'.http_build_query(['tab'=>'slots']+array_filter($filters,static fn($value)=>$value!==null && $value!==''));
}

function slots_screen(): void {
    $edit=isset($_GET['id'])?one('SELECT * FROM slots WHERE id=?',[id($_GET['id'])]):null;
    if (isset($_GET['id']) && !$edit) fail('Slot not found.',404);
    $day=date_input($_GET,'date',false,false);
    $month=field($_GET,'month',7)??substr($day??$edit['starts_at']??date('Y-m-d'),0,7);
    if ($day) $month=substr($day,0,7);
    $monthStart=new DateTimeImmutable(date_input(['month'=>$month.'-01'],'month'));
    if ($monthStart->format('Y-m')!==$month) fail('Choose a valid month.');
    $nextMonth=$monthStart->modify('+1 month');
    $states=['open'=>'Open','pending'=>'Pending','booked'=>'Booked','closed'=>'Closed','past'=>'Past'];
    $state=choice($_GET,'state',array_keys($states),false);
    $search=field($_GET,'q',100);
    $mode=choice($_GET,'mode',['single','bulk'],false);
    $filters=['month'=>$month,'state'=>$state,'q'=>$search];
    $stateSql="CASE WHEN r.status='approved' THEN 'booked' WHEN r.status='pending' THEN 'pending'
        WHEN s.starts_at<=NOW() THEN 'past' WHEN s.is_open=1 THEN 'open' ELSE 'closed' END";
    $query="FROM slots s LEFT JOIN requests r ON r.active_slot=s.id WHERE s.starts_at>=? AND s.starts_at<?";
    $params=[$monthStart->format('Y-m-d'),$nextMonth->format('Y-m-d')];
    if ($state) {
        $query.=" AND ($stateSql)=?";
        $params[]=$state;
    }
    if ($search!==null) {
        $query.=" AND (s.starts_at LIKE ? OR DATE_FORMAT(s.starts_at,'%l:%i %p') LIKE ?
            OR r.client_name LIKE ? OR CONCAT('CRF-',YEAR(r.received_at),'-',LPAD(r.id,GREATEST(4,LENGTH(r.id)),'0')) LIKE ?)";
        array_push($params,...array_fill(0,4,'%'.reference_search($search).'%'));
    }
    $counts=array_column(rows("SELECT DATE(s.starts_at) AS day,COUNT(*) AS total $query GROUP BY DATE(s.starts_at)",$params),'total','day');
    if ($day) {
        $query.=' AND s.starts_at>=? AND s.starts_at<DATE_ADD(?,INTERVAL 1 DAY)';
        array_push($params,$day,$day);
    }
    $list=rows("SELECT s.id,s.starts_at,r.id AS request_id,r.client_name,($stateSql) AS state
        $query ORDER BY s.starts_at LIMIT 51 OFFSET ".page_offset(),$params);
    $today=date('Y-m-d');
    admin_title('Appointments / Philippine time','Availability');
    ?>
    <div class="admin-actions mb-3" aria-label="Create appointment slots">
      <a class="btn btn-primary" href="<?= e(slots_url($filters+['date'=>$day,'mode'=>'single'])) ?>#slot-editor">Create single slot</a>
      <a class="btn btn-outline-primary" href="<?= e(slots_url($filters+['date'=>$day,'mode'=>'bulk'])) ?>#slot-editor">Create bulk slots</a>
    </div>
    <?php if ($mode || $edit): slot_editor($edit,$mode,$day,$filters); endif; ?>
    <form class="panel filterbar mb-3" method="get" aria-label="Search availability">
      <input type="hidden" name="tab" value="slots">
      <input type="hidden" name="month" value="<?= e($month) ?>">
      <?php input('Time, client or CRF','q',$search); select_field('Slot status','state',$states,$state);
      input('Appointment date','date',$day,'date'); button('Apply filters'); ?>
      <a class="btn btn-outline-secondary" href="<?= e(slots_url(['month'=>$month])) ?>">Clear</a>
    </form>

    <section class="panel slot-calendar mb-3" aria-labelledby="calendar-month">
      <div class="calendar-heading">
        <h2 id="calendar-month"><?= e($monthStart->format('F Y')) ?></h2>
        <nav class="admin-actions" aria-label="Calendar months">
          <a class="btn btn-outline-secondary" aria-label="Previous month" href="<?= e(slots_url(array_replace($filters,['month'=>$monthStart->modify('-1 month')->format('Y-m')]))) ?>">←</a>
          <a class="btn btn-outline-secondary" href="<?= e(slots_url(array_replace($filters,['month'=>substr($today,0,7),'date'=>$today]))) ?>">Today</a>
          <a class="btn btn-outline-secondary" aria-label="Next month" href="<?= e(slots_url(array_replace($filters,['month'=>$nextMonth->format('Y-m')]))) ?>">→</a>
        </nav>
      </div>
      <p class="small">Counts reflect the time, client and status filters. Select a day to see its slots.</p>
      <div class="calendar-grid">
        <?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $label): ?>
          <div class="calendar-weekday"><?= e($label) ?></div>
        <?php endforeach; ?>
        <?php for ($i=1;$i<(int)$monthStart->format('N');$i++): ?><span class="calendar-empty" aria-hidden="true"></span><?php endfor; ?>
        <?php for ($cell=$monthStart;$cell<$nextMonth;$cell=$cell->modify('+1 day')):
            $key=$cell->format('Y-m-d');
            $total=(int)($counts[$key]??0);
            $description=$cell->format('l, F j').', '.$total.($total===1?' slot':' slots');
            if ($key===$today) $description.=', today';
            ?>
            <a class="calendar-day<?= $key===$today?' calendar-today':'' ?>"
               href="<?= e(slots_url($filters+['date'=>$key])) ?>#slot-agenda"
               aria-label="<?= e($description) ?>"<?= $day===$key?' aria-current="date"':'' ?>>
              <span><?= e($cell->format('j')) ?></span>
              <?php if ($total): ?><small aria-hidden="true"><?= $total ?><span class="calendar-slot-label"> <?= $total===1?'slot':'slots' ?></span></small><?php endif; ?>
            </a>
        <?php endfor; ?>
      </div>
    </section>
    <section class="panel" id="slot-agenda" tabindex="-1">
      <h2><?= $day?e((new DateTimeImmutable($day))->format('l, F j')):e($monthStart->format('F')).' slots' ?></h2>
      <?php if ($day): ?><p><a href="<?= e(slots_url($filters)) ?>#slot-agenda">Show the whole month</a></p><?php endif; ?>
      <?php if (!$list): ?><p>No matching slots.</p><?php else: ?>
      <div class="table-responsive">
        <table class="table"><thead><tr><th scope="col">Date and time</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
        <tbody><?php foreach (array_slice($list,0,50) as $slot): ?>
          <tr><td><?= e(human_date($slot['starts_at'])) ?></td><td><?php badge($slot['state']); ?></td>
          <td><?php if ($slot['request_id']): ?>
            <a href="?tab=request&amp;id=<?= (int)$slot['request_id'] ?>">View request</a><br><small><?= e($slot['client_name']) ?></small>
          <?php elseif (in_array($slot['state'],['open','closed'],true)): ?>
            <a href="<?= e(slots_url($filters+['date'=>$day,'id'=>$slot['id']])) ?>#slot-editor">Edit</a>
            <form method="post" class="d-inline"><?= csrf_input() ?>
              <input type="hidden" name="action" value="slot"><input type="hidden" name="id" value="<?= (int)$slot['id'] ?>">
              <input type="hidden" name="starts_at" value="<?= e(local_time($slot['starts_at'])) ?>">
              <button class="btn btn-link" name="is_open" value="<?= $slot['state']==='open'?'0':'1' ?>"><?= $slot['state']==='open'?'Close':'Reopen' ?></button>
            </form>
          <?php else: ?>—<?php endif; ?></td></tr>
        <?php endforeach; ?></tbody></table>
      </div><?php endif; pagination(count($list)>50); ?>
    </section>
    <?php
}

function slot_editor(?array $edit,?string $mode,?string $day,array $filters): void {
    $bulk=$mode==='bulk' && !$edit;
    $today=date('Y-m-d');
    $firstDay=max($day??$today,$today);
    ?>
    <section class="panel mb-3" id="slot-editor" tabindex="-1">
      <div class="calendar-heading">
        <h2><?= $edit?'Edit slot':($bulk?'Create bulk slots':'Create a single slot') ?></h2>
        <a href="<?= e(slots_url($filters+['date'=>$day])) ?>">Close editor</a>
      </div>
      <?php if ($bulk): ?>
        <p>Add up to eight times per day across a date range of up to 31 days. Existing slots are preserved.</p>
        <?php form_start('slot_series');
        input('From','from',$_POST['from']??$firstDay,'date',true);
        input('Through','through',$_POST['through']??$firstDay,'date',true);
        input('Times (24-hour, separated by spaces)','times',$_POST['times']??'09:00 11:00 14:00','text',true,90); ?>
        <fieldset class="field"><legend>Weekdays</legend><div class="checks">
          <?php $checked=$_POST['weekdays']??['1','2','3','4','5'];
          foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $index=>$label): ?>
            <label><input type="checkbox" class="form-check-input" name="weekdays[]" value="<?= $index+1 ?>"<?= is_array($checked)&&in_array((string)($index+1),$checked,true)?' checked':'' ?>> <?= e($label) ?></label>
          <?php endforeach; ?>
        </div></fieldset>
        <?php button('Create slots'); ?></form>
      <?php else: ?>
        <?php form_start('slot',$edit?(int)$edit['id']:null);
        input('Date and time','starts_at',$_POST['starts_at']??($edit?local_time($edit['starts_at']):$firstDay.'T09:00'),'datetime-local',true);
        select_field('Availability','is_open',['1'=>'Open','0'=>'Closed'],$_POST['is_open']??$edit['is_open']??1,true);
        button($edit?'Save slot':'Create slot'); ?></form>
      <?php endif; ?>
    </section>
    <?php
}

const STAFF_NOTIFICATION_SOURCE='FROM requests r JOIN slots s ON s.id=r.slot_id
    LEFT JOIN meetings m ON m.request_id=r.id LEFT JOIN site_visits v ON v.request_id=r.id
    LEFT JOIN projects p ON p.request_id=r.id';

function notification_groups(): array {
    return [
        'meetings'=>['Client meetings today','Approved appointments without a recorded meeting outcome.',
            "r.status='approved' AND m.request_id IS NULL AND s.starts_at>=CURDATE() AND s.starts_at<DATE_ADD(CURDATE(),INTERVAL 1 DAY)",'s.starts_at'],
        'pending'=>['Pending requests for today','Review these requests before the appointment time.',
            "r.status='pending' AND s.starts_at>NOW() AND s.starts_at<DATE_ADD(CURDATE(),INTERVAL 1 DAY)",'s.starts_at'],
        'overdue'=>['Overdue requests','Includes unreviewed past appointments and requests that expired in the last seven days.',
            "s.starts_at<=NOW() AND (r.status='pending' OR (r.status='expired' AND s.starts_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)))", 's.starts_at'],
        'unrecorded'=>['Past meetings without an outcome','Review earlier approved appointments that still need an outcome.',
            "r.status='approved' AND m.request_id IS NULL AND s.starts_at<CURDATE()", 's.starts_at'],
        'visits'=>['Site visits today','Scheduled site visits for active requests and projects.',
            "r.status='approved' AND (p.status IS NULL OR p.status='ongoing') AND v.starts_at>=CURDATE() AND v.starts_at<DATE_ADD(CURDATE(),INTERVAL 1 DAY)",'v.starts_at'],
    ];
}
function staff_notification_count(): int {
    $conditions=array_column(notification_groups(),2);
    $where='('.implode(') OR (',$conditions).')';
    return (int)one('SELECT COUNT(*) AS total FROM (SELECT r.id '.STAFF_NOTIFICATION_SOURCE.
        " WHERE $where LIMIT 100) AS notifications")['total'];
}
function notifications_screen(): void {
    $groups=notification_groups();
    $selected=choice($_GET,'group',array_keys($groups),false);
    admin_title('Operations / Philippine time','Notifications');
    ?>
    <p>Appointment reminders and follow-ups for <?= e(date('l, F j, Y')) ?>.</p>
    <nav class="admin-actions mb-3" aria-label="Notification groups">
      <a class="btn <?= $selected?'btn-outline-primary':'btn-primary' ?>" href="?tab=notifications"<?= $selected?'':' aria-current="page"' ?>>All notifications</a>
      <?php foreach ($groups as $key=>[$label]): ?>
        <a class="btn <?= $selected===$key?'btn-primary':'btn-outline-primary' ?>" href="?tab=notifications&amp;group=<?= e($key) ?>"<?= $selected===$key?' aria-current="page"':'' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="notification-list">
      <?php foreach ($groups as $key=>[$label,$description,$condition,$time]):
        if ($selected && $selected!==$key) continue;
        $limit=$selected?50:5;
        $offset=$selected?page_offset():0;
        $items=rows("SELECT r.id,r.client_name,r.received_at,r.status,$time AS due_at ".STAFF_NOTIFICATION_SOURCE.
            " WHERE $condition ORDER BY due_at,r.id LIMIT ".($limit+1)." OFFSET ".$offset);
        ?>
        <section class="panel notification-group" aria-labelledby="notification-<?= e($key) ?>">
          <h2 id="notification-<?= e($key) ?>"><?= e($label) ?></h2>
          <p><?= e($description) ?></p>
          <?php if (!$items): ?><p class="notification-empty">No items in this group.</p><?php else: ?>
            <ul><?php foreach (array_slice($items,0,$limit) as $item): ?>
              <li><div><strong><?= e($item['client_name']) ?></strong><br><small><?= e(human_date($item['due_at'])) ?> PHT</small><?php if($key==='overdue'): ?> <?php badge($item['status']); endif; ?></div>
                <a href="?tab=request&amp;id=<?= (int)$item['id'] ?><?= $key==='unrecorded'?'#meeting':'' ?>"><?= e(form_no($item)) ?> <small>View request</small></a>
              </li>
            <?php endforeach; ?></ul>
          <?php endif; ?>
          <?php if ($selected): pagination(count($items)>$limit);
          elseif (count($items)>$limit): ?><a href="?tab=notifications&amp;group=<?= e($key) ?>">View all <?= e(strtolower($label)) ?></a><?php endif; ?>
        </section>
      <?php endforeach; ?>
    </div>
    <?php
}
