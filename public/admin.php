<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
foreach (['booking','content','accounts','view','admin-views'] as $module) require ROOT.'/app/'.$module.'.php';
header('Cache-Control: no-store');
$tab='dashboard';$user=null;$error=null;$code=null;$notificationCount=0;
$tabs=['dashboard'=>'Dashboard','requests'=>'Requests','slots'=>'Availability','projects'=>'Projects','history'=>'History','notifications'=>'Notifications','messages'=>'Messages','cms'=>'Website CMS','activity'=>'Activity','accounts'=>'Accounts'];
try {
    $tab=choice($_GET,'tab',[...array_keys($tabs),'request','reset','print'],false)??'dashboard';
    $user=admin();
    if ($tab==='accounts' && $user && $user['role']!=='owner') {
        $tab='dashboard';
        fail('This action requires an owner account.',403);
    }
    if (method()==='POST') {
        check_csrf($_POST);
        $action=field($_POST,'action',40,true);
        if ($action==='login') { login($_POST); redirect('admin.php'); }
        if ($action==='reset') { reset_password($_POST); $_SESSION=[]; session_regenerate_id(true); flash('Password updated. Sign in with your new password.'); redirect('admin.php'); }
        $user=require_admin();
        if ($action==='logout') {
            audit($user,'sign out','Account '.$user['id']);
            $_SESSION=[]; session_regenerate_id(true); redirect('admin.php');
        }
        $record=isset($_POST['id'])?id($_POST['id']):null;
        $target='admin.php?tab='.$tab;
        switch($action) {
            case 'slot':
                save_slot($user,$_POST,$record);
                $target=slots_url(['date'=>substr($_POST['starts_at'],0,10)]); break;
            case 'slot_series':
                $created=create_slot_series($user,$_POST);
                flash($created ? "$created new slots created." : 'No new slots. Existing slots were preserved.');
                redirect(slots_url(['month'=>substr($_POST['from'],0,7)]));
            case 'meeting':
                $record=id($record); record_meeting($user,$record,$_POST);
                $target='admin.php?tab=request&id='.$record.inbox_filters(); break;
            case 'project':
                $record=id($record); save_project($user,$record,$_POST);
                $target='admin.php?tab=request&id='.$record.'#project'; break;
            case 'content':
            case 'delete_content':
            case 'image':
            case 'delete_image':
                $kind=choice($_POST,'kind',CONTENT_KINDS);
                if ($action==='content') $record=save_content($user,$kind,$record,$_POST);
                else {
                    $record=id($record);
                    content_entry($kind,$record,true);
                    if ($action==='delete_content') { delete_content($user,$kind,$record); $record=null; }
                    elseif ($action==='image') add_image($user,$record,$_POST,$_FILES['image']??[]);
                    else delete_image($user,id($_POST['image_id']??null),$record);
                }
                $target='admin.php?tab=cms&kind='.$kind.($record?'&id='.$record.'#entry-editor':''); break;
            case 'template':
                $event=choice($_POST,'event',EVENTS);
                $body=field($_POST,'body',800,true);
                if (in_array($event,['confirmation','cancelled'],true) && !str_contains($body,'{form}')) fail('Include {form} in this template.');
                if ($event==='cancelled' && (!str_contains($body,'{reason}') || !str_contains($body,'{rebook_link}')))
                    fail('Include {reason} and {rebook_link} in the cancellation template.');
                if (mb_strlen(strtr($body,['{form}'=>str_repeat('X',25),'{appointment}'=>str_repeat('X',32),'{visit}'=>str_repeat('X',32),'{reason}'=>str_repeat('X',255),'{rebook_link}'=>str_repeat('X',120)]))>1000)
                    fail('The template is too long once its placeholders are filled.');
                tx(function () use ($event,$body,$user) {
                    run('UPDATE message_templates SET body=? WHERE event=?',[$body,$event]);
                    audit($user,'edit template',$event);
                });
                $target='admin.php?tab=messages'; break;
            case 'access':
                staff_access(require_admin(true),id($record),$_POST);
                $target='admin.php?tab=accounts'; break;
            case 'cancel':
                $record=id($record);
                cancel_appointment($user,$record,$_POST);
                $target='admin.php?tab=request&id='.$record.inbox_filters(); break;
            case 'staff':
                create_staff(require_admin(true),$_POST); $target='admin.php?tab=accounts'; break;
            case 'issue_reset':
                $code=reset_token(email_input($_POST),require_admin(true)); break;
            case 'print':
                break;
            default: fail('Unknown action.',400);
        }
        if (!in_array($action,['print','issue_reset'],true)) { flash('Changes saved.'); redirect($target); }
    }
} catch(Throwable $e) { $error=safe_error($e); http_response_code(status_code($e)); }
if ($tab==='print' && $user) {
    if (!$error) {
        try {
            $ids=$_POST['ids']??(isset($_GET['id'])?[$_GET['id']]:[]);
            if (!is_array($ids)||!count($ids)||count($ids)>50) fail('Select between 1 and 50 request forms.');
            $print=array_map('request_detail',array_unique(array_map('id',$ids)));
            $company=array_column(content_list('company',true),null,'slug');
            render_print($print,$company);
            exit;
        } catch(Throwable $e) { $error=safe_error($e); http_response_code(status_code($e)); }
    }
    $tab='requests';
}
$isAccessPage = $tab === 'reset' || !$user;
$requestNav = 'requests';
if (!$isAccessPage) {
    if ($tab==='request' && isset($_GET['id'])) {
        try {
            $reqId = id($_GET['id']);
            if (($_GET['from']??'')==='history') $requestNav = 'history';
            elseif (one('SELECT 1 FROM projects WHERE request_id=?',[$reqId])) $requestNav = 'projects';
            elseif (one("SELECT 1 FROM requests r LEFT JOIN meetings m ON m.request_id=r.id WHERE r.id=? AND (r.status='cancelled' OR m.outcome='inquiry')",[$reqId])) $requestNav = 'history';
        } catch(Throwable $e) { $requestNav = 'requests'; }
    }
    try { $notificationCount=staff_notification_count(); }
    catch(Throwable $e) { error_log((string)$e); }
}
$staffBreadcrumb=match($tab) {
    'dashboard'=>'Operations / Philippine time',
    'requests'=>'Appointments / Inbox',
    'request'=>$requestNav==='history'?'Appointments / Archive':($requestNav==='projects'?'Operations / Tracking':'Appointments / Inbox'),
    'slots'=>'Appointments / Schedule',
    'projects'=>'Operations / Tracking',
    'history'=>'Appointments / Archive',
    'notifications'=>'Operations / Follow-up',
    'messages'=>'Communication / SMS and Viber',
    'cms'=>'Public website / Content management',
    'activity'=>'Operations / Audit trail',
    'accounts'=>'Access / Owner controls',
    default=>'Operations',
};
page_start($tab==='reset'?'Reset password':($user?($tabs[$tab]??'Request details'):'Staff sign-in'),$isAccessPage?'admin admin-auth':'admin');
?>
<?php if (!$isAccessPage): ?>
<div class="staff-workspace">
  <aside class="staff-sidebar">
    <div class="staff-sidebar-inner">
      <div class="staff-brand">
        <a class="wordmark" href="admin.php"><img src="assets/brand.png" width="40" height="40" alt=""><span class="staff-brand-name">Prime Pool<small>Operations</small></span></a>
        <button type="button" class="btn btn-outline-secondary staff-menu-toggle" hidden aria-expanded="false" aria-controls="staff-menu">Menu</button>
      </div>
      <div class="staff-menu" id="staff-menu">
        <?php $navGroups=['Workspace'=>['dashboard','requests','slots','projects'],'Manage'=>['cms','messages','notifications','activity'],'More'=>['history','accounts']]; ?>
        <?php foreach($navGroups as $group=>$keys): ?>
        <section class="staff-nav-group" aria-label="<?= e($group) ?>">
          <p class="staff-group-label"><?= e($group) ?></p>
          <nav aria-label="<?= e($group) ?>">
            <?php foreach($keys as $key):
              if($key==='accounts' && $user['role']!=='owner') continue;
              $active=$tab===$key || ($tab==='request' && $key===$requestNav); ?>
              <a href="admin.php?tab=<?= e($key) ?>"<?= $active?' aria-current="page"':'' ?>
                <?= $key==='notifications' && $notificationCount?'aria-describedby="staff-notification-count"':'' ?>>
                <span><?= e($tabs[$key]) ?></span>
                <?php if ($key==='notifications' && $notificationCount): ?>
                  <span class="staff-notification-count" aria-hidden="true"><?= $notificationCount===100?'99+':$notificationCount ?></span>
                <?php endif; ?>
              </a>
            <?php endforeach; ?>
          </nav>
        </section>
        <?php endforeach; ?>
        <?php if ($notificationCount): ?>
          <span hidden id="staff-notification-count"><?= $notificationCount===100?'More than 99':$notificationCount ?> items need attention</span>
        <?php endif; ?>
        <form method="post" action="admin.php"><?= csrf_input() ?><button class="btn btn-outline-secondary" name="action" value="logout">Sign out</button></form>
      </div>
    </div>
  </aside>
  <header class="staff-topbar">
    <p><?= e($staffBreadcrumb) ?></p>
    <div><span>Prime Pool Peninsula</span><span class="staff-avatar" aria-hidden="true">PP</span></div>
  </header>
<?php else: ?>
<header class="admin-header">
  <a class="wordmark" href="index.php"><img src="assets/brand.png" width="40" height="40" alt=""> Prime Pool / Operations</a>
  <a href="index.php">Company website ↗</a>
</header>
<?php endif; ?>
<main id="main" class="admin-main<?= $isAccessPage?' admin-access':'' ?>">
<?php if ($isAccessPage): ?>
  <section class="admin-login" aria-labelledby="access-heading">
  <?php if ($tab==='reset'): ?>
    <h1 id="access-heading">Reset password</h1>
    <p class="access-intro">Enter the one-time code from your administrator and choose a new password.</p>
    <?php notice($error); ?>
    <?php form_start('reset'); input('One-time code','token','','text',true,64,'one-time-code'); input('New password (12–72 characters)','password','','password',true,72,'new-password'); button('Update password'); ?></form>
    <div class="access-help"><a href="admin.php">Back to sign-in</a></div>
  <?php else: ?>
    <h1 id="access-heading">Staff sign-in</h1>
    <p class="access-intro">Manage Prime Pool appointments and projects.</p>
    <?php notice($error); ?>
    <?php form_start('login'); input('Work email','email',$_POST['email']??'','email',true,254,'username'); input('Password','password','','password',true,72,'current-password'); button('Sign in'); ?></form>
    <div class="access-help"><a href="admin.php?tab=reset">Use a password reset code</a></div>
  <?php endif; ?>
  </section>
<?php else: ?>
  <?php notice($error); ?>
  <?php try {
      match($tab) {
          'dashboard'=>dashboard(),
          'requests'=>requests_screen(),
          'request'=>request_screen(id($_GET['id']??null)),
          'slots'=>slots_screen(),
          'projects'=>projects_screen(),
          'history'=>history_screen(),
          'cms'=>cms_screen(),
          'notifications'=>notifications_screen(),
          'messages'=>messages_screen(),
          'activity'=>activity_screen(),
          'accounts'=>accounts_screen(require_admin(true),$code),
          default=>null
      };
  } catch(Throwable $e) { notice(safe_error($e)); http_response_code(status_code($e)); } ?>
<?php endif; ?>
</main>
<?php if (!$isAccessPage): ?></div><?php endif; ?>
<?php page_end(); ?>
