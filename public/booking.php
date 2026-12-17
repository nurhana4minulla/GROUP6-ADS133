<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
require ROOT.'/app/booking.php';
require ROOT.'/app/content.php';
require ROOT.'/app/view.php';
require ROOT.'/app/public-layout.php';
$error=null;$slots=[];$company=[];$rebook=null;$rebookError=null;
header('Cache-Control: no-store');
$confirmation=null;
if (($_SESSION['receipt_until']??0)<time()) unset($_SESSION['booking_confirmation']);
if (isset($_GET['receipt']) && method()==='GET') $confirmation=$_SESSION['booking_confirmation']??null;
$data=method()==='POST'?$_POST:[];
$rebookToken=method()==='POST'?($_POST['rebook_token']??null):($_GET['rebook']??null);
if (is_string($rebookToken) && trim($rebookToken)!=='') {
    $rebookToken=trim($rebookToken);
    $rebook=rebook_lookup($rebookToken);
    if (!$rebook && !$confirmation) $rebookError='This rebooking link is invalid or has already been used. You can still book a new appointment below.';
}
if (method()==='GET' && $rebook) {
    $data=rebook_prefill($rebook);
}
try {
    if (method()==='POST') {
        check_csrf($data);
        rate('booking-ip',remote_ip(),20);
        $_SESSION['booking_confirmation']=submit_request($data);
        $_SESSION['receipt_until']=time()+1800;
        redirect('booking.php?receipt=1');
    }
} catch(Throwable $e) { $error=safe_error($e); http_response_code(status_code($e)); }
try {
    if ($confirmation) {
        // The session stores the request ID after a successful submission.
        $current=one('SELECT r.status,s.starts_at FROM requests r JOIN slots s ON s.id=r.slot_id WHERE r.id=?',[$confirmation['id']]);
    }
    $slots=availability();
    $company=array_column(content_list('company'),null,'slug');
}
catch(Throwable $e) { $error=safe_error($e); http_response_code(status_code($e)); }
function other_field(string $name,string $control,array $data,string $placeholder='e.g., Please specify'): void {
    echo '<div data-other="'.e($control).'">';
    input('If other, please specify',$name,$data[$name]??'','text',false,160,'','','',$placeholder);
    echo '</div>';
}
page_start('Book an appointment');
public_header('booking');
?>
<main id="main" class="reading booking">
  <header class="booking-hero">
    <p class="page-context">In-person consultation · Zamboanga City</p>
    <h1><?= $rebook?'Rebook your appointment':'Book an appointment' ?></h1>
    <p class="lede">Choose an available time for an in-person consultation in Zamboanga City. Your selected time is booked when you submit your request.</p>
  </header>
  <?php notice($error ?? $rebookError); ?>
  <?php if ($confirmation): ?>
    <section class="confirmation" role="status">
      <p class="page-context">Appointment booked</p><h2><?= e($confirmation['form_number']) ?></h2>
      <p>Confirmed appointment: <strong><?= e(human_date($confirmation['starts_at'])) ?> PHT</strong></p>
      <?php if (!empty($confirmation['rescheduled_from_form'])): ?>
        <p>Rebooked from cancelled appointment <strong><?= e($confirmation['rescheduled_from_form']) ?></strong>.</p>
      <?php endif; ?>
      <p>Received <?= e(human_date($confirmation['received_at'])) ?> PHT. Keep your reference code. An automated <?= str_contains((string)($confirmation['contact_method']??''),'Viber')?'Viber':'SMS' ?> booking confirmation and day-before reminder have been scheduled.</p>
      <div class="admin-actions my-3 no-print">
        <button hidden type="button" class="btn btn-outline-primary" data-copy="<?= e($confirmation['form_number']) ?>">Copy reference</button>
        <button type="button" class="btn btn-outline-primary" data-print>Print / Save receipt</button>
      </div>
      <?php if (!empty($current)): ?>
        <p>Current status <?php badge($current['status']); ?></p>
      <?php endif; ?>
      <p class="small">This receipt is available in this browser for 30 minutes or until your next booking.</p>
      <div class="admin-actions no-print">
        <a href="booking.php?receipt=1">Refresh status</a>
        <a href="index.php">Return to the company website ↗</a>
      </div>
    </section>
  <?php elseif (!$slots): ?>
    <p class="lede">There are no appointment times available online right now. <a href="index.php?page=contact">Contact our team</a> to discuss your project.</p>
  <?php else: ?>
  <?php if ($rebook): ?>
    <div class="alert alert-info" role="status">
      <strong>Rebooking <?= e($rebook['form_number']) ?></strong> (originally <?= e(human_date($rebook['starts_at'])) ?> PHT).
      <?php if (!empty($rebook['cancellation_reason'])): ?> Reason: <?= e($rebook['cancellation_reason']) ?>.<?php endif; ?>
      Your previous information has been filled in below—just select a new date and time.
    </div>
  <?php endif; ?>
  <form method="post" class="stack booking-form">
    <?= csrf_input() ?>
    <?php if ($rebook): ?><input type="hidden" name="rebook_token" value="<?= e($rebook['rebook_token']) ?>"><?php endif; ?>
    <div class="honeypot" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
    <ol class="booking-progress" aria-label="Booking steps">
      <li data-step-indicator="0" aria-current="step"><span>01</span><strong>Appointment</strong></li>
      <li data-step-indicator="1"><span>02</span><strong>Your details</strong></li>
      <li data-step-indicator="2"><span>03</span><strong>Project</strong></li>
      <li data-step-indicator="3"><span>04</span><strong>Site details</strong></li>
    </ol>
    <p class="booking-step-status" data-step-status aria-live="polite">Step 1 of 4: Appointment time</p>
    <?php $dates=[]; foreach($slots as $slot) $dates[substr($slot['starts_at'],0,10)][]=$slot; ?>
    <section class="booking-step" data-booking-step="0" aria-label="Step 1: Appointment time">
    <fieldset class="form-section"><legend><span class="step-number" aria-hidden="true">01</span> Appointment time</legend>
      <p>Open appointments · Philippine time</p>
      <div class="slot-list">
      <?php foreach($dates as $day=>$times): ?>
        <div class="slot-day"><strong><?= e(date('D, M j',strtotime($day))) ?></strong><div>
        <?php foreach($times as $slot): ?>
          <label class="slot-time"><input type="radio" name="slot_id" value="<?= (int)$slot['id'] ?>" required<?= (string)($data['slot_id']??'')===(string)$slot['id']?' checked':'' ?>>
          <span><?= e(date('g:i A',strtotime($slot['starts_at']))) ?></span></label>
        <?php endforeach; ?></div></div>
      <?php endforeach; ?>
      </div>
    </fieldset>
    <div class="wizard-controls wizard-controls-next"><span></span><button class="btn btn-primary" type="button" data-step-next>Continue to your details <span aria-hidden="true">→</span></button></div>
    </section>
    <section class="booking-step" data-booking-step="1" aria-label="Step 2: Client information">
    <fieldset class="form-section"><legend><span class="step-number" aria-hidden="true">02</span> Client information</legend><div class="form-grid">
      <?php
      echo '<div class="client-kind-field">';
      select_field('I’m booking as','client_kind',['individual'=>'An individual','company'=>'A company'],$data['client_kind']??'individual',true);
      echo '</div>';

      echo '<div data-condition="client_kind" data-equals="individual">';
      input('First Name','first_name',$data['first_name']??'','text',true,80,'given-name','','','e.g., Juan');
      echo '</div>';
      echo '<div data-condition="client_kind" data-equals="individual">';
      input('Last Name','last_name',$data['last_name']??'','text',true,80,'family-name','','','e.g., Dela Cruz');
      echo '</div>';

      echo '<div class="company-name-field" data-condition="client_kind" data-equals="company" hidden>';
      input('Company Name','company_name',$data['company_name']??($data['client_name']??''),'text',true,160,'organization','','','e.g., Peninsula Supplies');
      echo '</div>';
      echo '<div data-condition="client_kind" data-equals="company" hidden>';
      input('Contact Person First Name','contact_person_first_name',$data['contact_person_first_name']??'','text',true,80,'given-name','','','e.g., Maria');
      echo '</div>';
      echo '<div data-condition="client_kind" data-equals="company" hidden>';
      input('Contact Person Last Name','contact_person_last_name',$data['contact_person_last_name']??'','text',true,80,'family-name','','','e.g., Santos');
      echo '</div>';

      input('Mobile Number','mobile',$data['mobile']??'','tel',true,30,'tel','','','e.g., 0917 123 4567');
      input('Email','email',$data['email']??'','email',false,254,'email','','','e.g., juan@email.com');

      echo '<fieldset class="field preferred-contact"><legend>Preferred contact methods</legend><div class="checks">';
      $selectedContacts=is_array($data['contact_method']??null)?$data['contact_method']:($data['contact_method']??'');
      $selectedContacts=is_array($selectedContacts)?$selectedContacts:($selectedContacts!==''?[$selectedContacts]:[]);
      foreach (CONTACT as $method) {
        $checked=in_array($method,$selectedContacts,true)||($method==='Facebook Messenger'&&in_array('Messenger',$selectedContacts,true))||($method==='Call'&&in_array('Mobile Call / SMS',$selectedContacts,true))||($method==='SMS'&&in_array('Mobile Call / SMS',$selectedContacts,true));
        echo '<label><input class="form-check-input" type="checkbox" name="contact_method[]" value="'.e($method).'"'.($checked?' checked':'').' > '.e($method).'</label>';
      }
      echo '</div></fieldset>';
      echo '<div data-contact-detail="Other" hidden>';
      input('Specify other contact method','contact_other',$data['contact_other']??'','text',false,160,'','','','e.g., Telegram @juanbuilds');
      echo '</div>';
      echo '<div data-contact-detail="Facebook Messenger" hidden>';
      input('Facebook Name / Profile Link','messenger_detail',$data['messenger_detail']??'','text',false,160,'','','','e.g., Juan Dela Cruz (FB)');
      echo '</div>';

      input('Project Site City or Area','site_area',$data['site_area']??'','text',true,160,'address-level2','','','e.g., Zamboanga City'); ?>
    </div></fieldset>
    <div class="wizard-controls"><button class="btn btn-outline-primary" type="button" data-step-prev><span aria-hidden="true">←</span> Back</button><button class="btn btn-primary" type="button" data-step-next>Continue to project <span aria-hidden="true">→</span></button></div>
    </section>
    <section class="booking-step" data-booking-step="2" aria-label="Step 3: Project information">
    <fieldset class="form-section"><legend><span class="step-number" aria-hidden="true">03</span> Project information</legend><div class="form-grid">
      <?php select_field('Project type','project_type',TYPES,$data['project_type']??'',true);
      echo '<div data-other="project_type">';
      input('Other project type','project_other',$data['project_other']??'','text',false,160,'','','','e.g., Resort pool upgrade');
      echo '</div>';
      select_field('Nature of request','nature',NATURE,$data['nature']??'',true);
      echo '<div data-other="nature">';
      input('Other nature of request','nature_other',$data['nature_other']??'','text',false,160,'','','','e.g., Annual pool inspection');
      echo '</div>';
      input('Project name (optional)','project_name',$data['project_name']??'','text',false,200,'','','','e.g., Laguna Pool Renovation'); ?>
    </div><?php textarea('Tell us about the project (optional)','notes',$data['notes']??'',3000,false,'e.g., A 10 m pool with a jacuzzi and water feature'); ?></fieldset>
    <div class="wizard-controls"><button class="btn btn-outline-primary" type="button" data-step-prev><span aria-hidden="true">←</span> Back</button><button class="btn btn-primary" type="button" data-step-next>Continue to site details <span aria-hidden="true">→</span></button></div>
    </section>
    <section class="booking-step" data-booking-step="3" aria-label="Step 4: Optional pool and site details">
      <fieldset class="form-section">
      <legend><span class="step-number" aria-hidden="true">04</span> Optional pool and site details</legend>
      <div class="form-grid">
        <?php select_field('Pool type','pool_type',POOL_TYPES,$data['pool_type']??'');
        echo '<div data-other="pool_type">';
        input('Other pool type','pool_other',$data['pool_other']??'','text',false,160,'','','','e.g., Lazy river');
        echo '</div>';
        select_field('Pool shape','shape',SHAPES,$data['shape']??'');
        echo '<div data-other="shape">';
        input('Other pool shape','shape_other',$data['shape_other']??'','text',false,160,'','','','e.g., Kidney shape');
        echo '</div>';
        input('Length (m)','length_m',$data['length_m']??'','number',false,8,'','0.1','','e.g., 8.0','0.1');
        input('Width (m)','width_m',$data['width_m']??'','number',false,8,'','0.1','','e.g., 4.0','0.1');
        input('Depth (m)','depth_m',$data['depth_m']??'','number',false,8,'','0.1','','e.g., 1.5','0.1'); ?>
      </div>
      <?php check_group('Pool features','features',FEATURES,$data); other_field('feature_other','features[]',$data);
      check_group('Existing facilities','facilities',FACILITIES,$data); other_field('facility_other','facilities[]',$data); ?>
      </fieldset>
      <p class="small text-secondary">We use the details you provide to confirm your appointment and send updates about your project.</p>
      <div class="wizard-controls"><button class="btn btn-outline-primary" type="button" data-step-prev><span aria-hidden="true">←</span> Back</button><?php button($rebook?'Confirm new appointment ↗':'Book appointment ↗'); ?></div>
    </section>
  </form>
  <?php endif; ?>
</main>
<?php public_footer($company); page_end(); ?>
