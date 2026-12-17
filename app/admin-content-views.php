<?php
declare(strict_types=1);
function cms_screen(): void {
    $kind=choice($_GET,'kind',CONTENT_KINDS,false)??'portfolio';
    $team=$kind==='team';
    $id=isset($_GET['id'])?id($_GET['id']):null;
    $entry=$id?content_entry($kind,$id,true):[];
    $core=core_entry($entry);
    $entries=content_list($kind,true);
    admin_title('Public website / Content management','Website CMS');
    ?>
    <div class="admin-actions mb-3">
    <?php foreach(['portfolio'=>'Portfolio','service'=>'Services','company'=>'Company information','team'=>'Team portfolios'] as $key=>$label): ?>
      <a class="btn <?= $kind===$key?'btn-primary':'btn-outline-primary' ?>" href="admin.php?tab=cms&amp;kind=<?= e($key) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
    </div>
    <div class="split">
      <section class="panel table-responsive">
        <h2><?= $team?'Team portfolios':e(ucfirst($kind)).' entries' ?></h2>
        <?php if ($team): ?><p>Published entries appear under Team portfolios on <a href="index.php?page=about#team-portfolios">About Us</a>.</p><?php endif; ?>
        <a class="btn btn-outline-primary mb-3" href="?tab=cms&amp;kind=<?= e($kind) ?>#entry-editor"><?= $team?'Add team member':'New entry' ?></a>
        <table class="table"><thead><tr><th scope="col"><?= $team?'Member':'Title' ?></th><th scope="col">State</th><th scope="col">Order</th></tr></thead>
        <tbody><?php foreach($entries as $item): ?>
          <tr><td><a href="admin.php?tab=cms&amp;kind=<?= e($kind) ?>&amp;id=<?= (int)$item['id'] ?>#entry-editor"><?= e($item['title']) ?><br><small>Edit</small></a></td>
          <td><?php badge($item['published']?'published':'draft'); ?></td><td><?= e($item['sort_order']) ?></td></tr>
        <?php endforeach; ?></tbody></table>

      </section>
      <div class="stack">
      <section class="panel" id="entry-editor" tabindex="-1"><h2><?= $team?($id?'Edit team member':'Add team member'):($id?'Edit entry':'Create entry') ?></h2>
        <?php if ($id): ?>
          <details class="mb-3"><summary>Preview saved entry</summary>
            <h3><?= e($entry['title']) ?></h3><p><?= nl2br(e($entry['description'])) ?></p>
            <?php if ($team && !empty($entry['external_url'])): ?><p><a href="<?= e($entry['external_url']) ?>" target="_blank" rel="noopener noreferrer">Open portfolio link ↗</a></p><?php endif; ?>
            <?php foreach($entry['images'] as $image): ?><img class="img-fluid" src="<?= e(image_url($image)) ?>" alt="<?= e($image['alt']) ?>"><?php endforeach; ?>
          </details>
        <?php endif; form_start('content',$id); ?>
        <input type="hidden" name="kind" value="<?= e($kind) ?>">
        <?php input($team?'Name':'Title','title',$_POST['title']??$entry['title']??'','text',true,180);
        if ($team):
            input('Portfolio URL','external_url',$_POST['external_url']??$entry['external_url']??'','url',true,2048);
        elseif ($core): ?>
          <p>Essential company section · <?= e($entry['slug']) ?></p>
          <input type="hidden" name="slug" value="<?= e($entry['slug']) ?>"><input type="hidden" name="published" value="1">
        <?php else:
            input('Slug (lowercase, hyphens allowed)','slug',$_POST['slug']??$entry['slug']??'','text',true,100);
        endif;
        textarea($team?'Short bio (optional)':'Description','description',$_POST['description']??$entry['description']??'',$team?500:10000,!$team);
        if($kind==='portfolio') {
            input('Category','category',$entry['category']??'','text',false,100);
            input('Location','location',$entry['location']??'','text',false,180);
            input('Project date (if known)','project_date',$entry['project_date']??'','date');
        }
        input('Display order','sort_order',$_POST['sort_order']??$entry['sort_order']??0,'number',true);
        if (!$core) select_field('Publication','published',['1'=>'Published','0'=>'Unpublished'],$_POST['published']??$entry['published']??($team?1:0),true);
        button('Save entry'); ?></form>
        <?php if($id && !$core): ?>
          <form method="post" class="mt-3" data-cms-api><?= csrf_input() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="kind" value="<?= e($kind) ?>">
            <button class="btn btn-outline-danger" name="action" value="delete_content" data-confirm="Delete this entry and remove its images from the website?">Delete entry</button>
          </form>
        <?php endif; ?>
      </section>
      <?php if($id): ?>
      <section class="panel"><h2><?= $team?'Profile photo':'Images' ?></h2>
        <?php if ($team): ?><p>Optional. About Us displays the first uploaded photo.</p><?php endif; ?>
        <div class="admin-images mb-3"><?php foreach($entry['images'] as $image): ?>
          <div><img src="<?= e(image_url($image)) ?>" alt="<?= e($image['alt']) ?>">
            <p class="small my-1"><?= e($image['alt']) ?></p>
            <?php form_start('delete_image',$id); ?>
              <input type="hidden" name="kind" value="<?= e($kind) ?>"><input type="hidden" name="image_id" value="<?= (int)$image['id'] ?>">
              <?php button('Remove','btn-sm btn-outline-danger'); ?>
            </form>
          </div>
        <?php endforeach; ?></div>
        <form method="post" enctype="multipart/form-data" class="stack">
          <?= csrf_input() ?><input type="hidden" name="action" value="image"><input type="hidden" name="kind" value="<?= e($kind) ?>"><input type="hidden" name="id" value="<?= $id ?>">
          <label class="field"><span>Image file (JPEG, PNG, WebP, up to 8 MB)</span><input class="form-control" type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label>
          <?php input('Alternative text','alt','','text',true,180); button('Upload image'); ?>
        </form>
      </section>
      <?php endif; ?>
      </div>
    </div>
    <?php
}
function messages_screen(): void {
    $placeholders=implode(',',array_fill(0,count(EVENTS),'?'));
    $templates=rows("SELECT * FROM message_templates WHERE event IN ($placeholders)
        ORDER BY FIELD(event,'confirmation','appointment_reminder','site_reminder','ongoing','completed','cancelled')",EVENTS);
    $status=choice($_GET,'status',['queued','sending','failed','sent','simulated','cancelled'],false);
    $last=one("SELECT updated_at FROM setup_state WHERE name='message-worker'")['updated_at']??null;
    $date=date_input($_GET,'date',false,false);
    $sql='SELECT m.*,r.id AS form_id,r.received_at FROM messages m JOIN requests r ON r.id=m.request_id WHERE 1=1';
    $params=[];
    if ($status) { $sql.=' AND m.status=?'; $params[]=$status; }
    if ($date) {
        $sql.=' AND m.due_at>=? AND m.due_at<DATE_ADD(?,INTERVAL 1 DAY)';
        array_push($params,$date,$date);
    }
    $messages=rows($sql.' ORDER BY m.id DESC LIMIT 51 OFFSET '.page_offset(),$params);
    $more=count($messages)>50;
    $messages=array_slice($messages,0,50);
    $eventTitles=[
        'confirmation'=>'Confirmation',
        'cancelled'=>'Cancellation',
        'appointment_reminder'=>'Appointment reminder',
        'site_reminder'=>'Site reminder',
        'ongoing'=>'Ongoing project',
        'completed'=>'Completed project',
    ];
    $eventTriggers=[
        'confirmation'=>'Request confirmed',
        'cancelled'=>'Appointment cancelled',
        'appointment_reminder'=>'Day before appointment',
        'site_reminder'=>'Before site visit',
        'ongoing'=>'Project started',
        'completed'=>'Project completed',
    ];
    admin_title('Communication / SMS and Viber','Messages');
    ?>
    <div class="messages-intro">
      <p>Messages sent to clients as their request moves through each status.</p>
      <span class="message-mode">Delivery mode · <?= config()['message_mode']==='live'?'Live gateway':'Demo log' ?></span>
    </div>
    <div class="messages-layout">
      <section class="panel message-log" aria-labelledby="message-log-heading">
        <div class="message-panel-heading">
          <h2 id="message-log-heading">Send log</h2>
          <nav class="message-status-tabs" aria-label="Filter messages by status">
            <?php foreach(['all'=>'All','queued'=>'Queued','sent'=>'Sent','failed'=>'Failed'] as $key=>$label):
              $query=['tab'=>'messages'];
              if ($date) $query['date']=$date;
              if ($key!=='all') $query['status']=$key;
              ?>
              <a href="admin.php?<?= e(http_build_query($query)) ?>"<?= ($key==='all'&&!$status)||$status===$key?' aria-current="page"':'' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
            <details class="message-more-status">
              <summary>More</summary>
              <div><?php foreach(['sending'=>'Sending','simulated'=>'Demo','cancelled'=>'Cancelled'] as $key=>$label):
                $query=['tab'=>'messages'];
                if ($date) $query['date']=$date;
                $query['status']=$key; ?>
                <a href="admin.php?<?= e(http_build_query($query)) ?>"<?= $status===$key?' aria-current="page"':'' ?>><?= e($label) ?></a>
              <?php endforeach; ?></div>
            </details>
          </nav>
        </div>
        <form class="message-date-filter" method="get">
          <input type="hidden" name="tab" value="messages">
          <?php if($status): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
          <?php input('Due date','date',$date,'date'); ?>
          <button class="btn btn-outline-primary" type="submit">Apply date</button>
          <?php if($date): ?><a href="admin.php?<?= e(http_build_query(array_filter(['tab'=>'messages','status'=>$status]))) ?>">Clear date</a><?php endif; ?>
        </form>
        <?php if($messages): ?>
          <div class="table-responsive"><table class="table">
            <thead><tr><th scope="col">Form</th><th scope="col">Message</th><th scope="col">Due</th><th scope="col">Status</th></tr></thead>
            <tbody><?php foreach($messages as $m): ?>
              <tr><td><a href="admin.php?tab=request&amp;id=<?= (int)$m['form_id'] ?>"><?= e(form_no(['id'=>$m['form_id'],'received_at'=>$m['received_at']])) ?></a></td>
              <td><strong><?= e($eventTitles[$m['event']]??ucfirst(str_replace('_',' ',$m['event']))) ?> · <?= e(strtoupper($m['channel'])) ?></strong><br><?= e($m['body']) ?></td>
              <td><?= e(human_date($m['due_at'])) ?></td><td><?php badge($m['status']); ?>
              <?php if($m['processed_at']): ?><br><small><?= e(human_date($m['processed_at'])) ?></small><?php endif; ?>
              <?php if($m['error']): ?><br><small><?= e($m['error']) ?></small><?php endif; ?></td></tr>
            <?php endforeach; ?></tbody>
          </table></div>
        <?php else: ?>
          <div class="message-empty">
            <span class="message-empty-icon" aria-hidden="true">✉</span>
            <strong><?= ($status||$date)?'No matching messages':'No messages queued yet' ?></strong>
            <p><?= ($status||$date)?'Try a different delivery status or due date.':'When you confirm a request or change its status, the matching message appears here before it is sent.' ?></p>
            <a class="btn btn-outline-primary" href="admin.php?tab=requests">Go to Requests</a>
          </div>
        <?php endif; ?>
        <footer class="message-log-footer">
          <span><?= $messages?'Showing '.(page_offset()+1).'–'.(page_offset()+count($messages)).($more?'+':'').' messages':'Showing 0 messages' ?></span>
          <?php pagination($more); ?>
        </footer>
      </section>
      <section class="panel message-templates" aria-labelledby="message-templates-heading">
        <h2 id="message-templates-heading">Message templates</h2>
        <p class="message-template-help">Insert field
          <?php foreach(['{form}','{appointment}','{visit}','{reason}','{rebook_link}'] as $field): ?><code><?= e($field) ?></code><?php endforeach; ?>
        </p>
        <?php foreach($templates as $index=>$t): ?>
          <details class="message-template"<?= $index===0?' open':'' ?>>
            <summary><span><strong><?= e($eventTitles[$t['event']]??ucfirst(str_replace('_',' ',$t['event']))) ?></strong>
              <small>Sent when: <?= e($eventTriggers[$t['event']]??'Request updated') ?></small></span><span class="message-template-chevron" aria-hidden="true">⌄</span>
            </summary>
            <?php form_start('template'); ?><input type="hidden" name="event" value="<?= e($t['event']) ?>">
              <?php textarea('Message text','body',$t['body'],800,true); ?>
              <div class="message-template-actions">
                <span data-template-count><?= mb_strlen($t['body']) ?> / 800 characters</span>
                <div>
                  <button class="btn btn-outline-primary" type="button" data-template-preview>Preview</button>
                  <button class="btn btn-primary" type="submit">Save template</button>
                </div>
              </div>
            </form>
          </details>
        <?php endforeach; ?>
      </section>
    </div>
    <dialog class="message-preview-dialog" data-template-preview-dialog aria-labelledby="message-preview-title">
      <div class="message-preview-heading">
        <div><h2 id="message-preview-title">Message preview</h2><p>Example with sample appointment details.</p></div>
        <button class="btn btn-outline-secondary" type="button" data-template-preview-close>Close</button>
      </div>
      <p class="message-preview-content" data-template-preview-content></p>
    </dialog>
    <p class="message-worker-status">Last worker run · <?= $last?e(human_date($last)).' PHT':'No run recorded' ?></p>
    <?php
}
function activity_screen(): void {
    $q=field($_GET,'q',100);
    $date=date_input($_GET,'date',false,false);
    $sql='SELECT a.*,u.email FROM activity a LEFT JOIN admins u ON u.id=a.admin_id WHERE 1=1';
    $params=[];
    if ($q) {
        $sql.=' AND (a.action LIKE ? OR a.target LIKE ? OR u.email LIKE ?)';
        $params=array_fill(0,3,'%'.$q.'%');
    }
    if ($date) {
        $sql.=' AND a.happened_at>=? AND a.happened_at<DATE_ADD(?,INTERVAL 1 DAY)';
        array_push($params,$date,$date);
    }
    $list=rows($sql.' ORDER BY a.id DESC LIMIT 51 OFFSET '.page_offset(),$params);
    admin_title('Operations / Audit trail','Activity');
    ?>
    <form method="get" class="filterbar mb-3"><input type="hidden" name="tab" value="activity">
      <?php input('Account, action or record','q',$q); input('Date','date',$date,'date'); button('Filter'); ?>
      <a class="btn btn-outline-secondary" href="?tab=activity">Clear</a>
    </form>
    <section class="panel table-responsive"><table class="table"><thead><tr><th scope="col">Time</th><th scope="col">Account</th><th scope="col">Action</th><th scope="col">Record</th></tr></thead>
    <tbody><?php foreach(array_slice($list,0,50) as $a): ?><tr><td><?= e(human_date($a['happened_at'])) ?></td><td><?= e($a['email']??'System') ?></td><td><?= e($a['action']) ?></td><td><?= e($a['target']) ?></td></tr><?php endforeach; ?></tbody>
    </table><?php if(!$list): ?><p>No matching activity.</p><?php endif; pagination(count($list)>50); ?></section>
    <?php
}
function accounts_screen(array $user,?string $code): void {
    $accounts=rows('SELECT id,email,role,enabled FROM admins ORDER BY role,email');
    admin_title('Access / Owner controls','Accounts');
    ?>
    <div class="split">
      <section class="panel"><h2>Staff accounts</h2><ul><?php foreach($accounts as $account): ?><li><?= e($account['email']) ?> · <?= e($account['role']) ?>
        <?php if ($account['role']==='staff'): ?>
          <form method="post" class="mb-3"><?= csrf_input() ?>
            <input type="hidden" name="action" value="access"><input type="hidden" name="id" value="<?= (int)$account['id'] ?>">
            <?php badge($account['enabled']?'active':'inactive'); ?>
            <button class="btn btn-link" name="enabled" value="<?= $account['enabled']?'0':'1' ?>" data-confirm="Change access for <?= e($account['email']) ?>?"><?= $account['enabled']?'Deactivate':'Reactivate' ?></button>
          </form>
        <?php endif; ?></li><?php endforeach; ?></ul></section>
      <div class="stack"><section class="panel"><h2>Add staff</h2>
        <?php form_start('staff'); input('Email','email','','email',true,254); input('Initial password (12–72 characters)','password','','password',true,72); button('Create account'); ?></form>
      </section>
      <section class="panel"><h2>Issue password reset code</h2><p>Give the code to the account holder privately. It expires in 30 minutes.</p>
        <?php if($code): ?><p class="alert alert-success"><code><?= e($code) ?></code></p><?php endif; ?>
        <?php form_start('issue_reset'); input('Account email','email','','email',true,254); button('Generate code'); ?></form>
      </section></div>
    </div>
    <?php
}
