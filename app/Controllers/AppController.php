<?php
namespace App\Controllers;
use App\Core\{DB,Security};
use PDO;
final class AppController {
 public function dispatch():void { $page=$_GET['page']??'dashboard'; if($page==='login'){$this->login();return;} if($page==='forgot-password'){$this->forgotPassword();return;} if($page==='logout'){session_destroy();header('Location: ?page=login');return;} Security::requireLogin();if($page==='history'){$page='readings';header('Location: ?page=readings');return;}try{if(!$this->canAccess($page)){http_response_code(403);throw new \RuntimeException('Anda tidak memiliki hak akses ke menu ini.');}if($page==='sync'){$this->sync();return;}if($_SERVER['REQUEST_METHOD']==='POST')Security::check();switch($page){case 'dashboard':$this->dashboard();break;case 'meters':$this->meters();break;case 'readings':$this->readings();break;case 'import':$this->importReadingsPage();break;case 'corrections':$this->monthlyCorrections();break;case 'bills':$this->bills();break;case 'payments':$this->payments();break;case 'invoice':$this->invoice();break;case 'tariffs':$this->tariffs();break;case 'users':Security::requireAdmin();$this->users();break;case 'access':Security::requireAdmin();$this->menuAccess();break;case 'reports':$this->reports();break;default:$this->dashboard();}}catch(\Throwable $e){$this->error($e->getMessage());}}
 private function login():void {
  $err='';
  if($_SERVER['REQUEST_METHOD']==='POST'){
   Security::check();
   $answer=(int)($_POST['captcha_answer']??-1);
   $expected=(int)($_SESSION['login_captcha_answer']??-2);
   unset($_SESSION['login_captcha_answer']);
   if($answer!==$expected){$err='Jawaban verifikasi penjumlahan salah.';}
   else {
   $q=DB::p()->prepare('SELECT * FROM users WHERE username=? AND active=1');
   $q->execute([trim($_POST['username']??'')]); $u=$q->fetch();
   if($u&&password_verify((string)($_POST['password']??''),$u['password_hash'])){session_regenerate_id(true);$_SESSION['uid']=(int)$u['id'];$_SESSION['user']=$u;$_SESSION['last']=time();if(!empty($_POST['remember_login'])){$p=session_get_cookie_params();setcookie(session_name(),session_id(),['expires'=>time()+30*86400,'path'=>$p['path'],'domain'=>$p['domain'],'secure'=>$p['secure'],'httponly'=>$p['httponly'],'samesite'=>$p['samesite']??'Lax']);}header('Location: ?');return;}
   $err='Username atau password salah.';
   }
  }
  $captchaA=random_int(1,20);$captchaB=random_int(1,20);$_SESSION['login_captcha_answer']=$captchaA+$captchaB;
  $this->layout('Login', function() use ($err,$captchaA,$captchaB) { ?>
   <div class="login-card"><h1>PENCATAT METER AIR</h1><p>Masuk untuk melanjutkan</p>
   <?php if($err): ?><div class="alert alert-danger"><?= Security::e($err) ?></div><?php endif; ?>
   <form method="post" id="loginForm"><?= $this->token() ?><label>Username</label><input class="form-control mb-3" id="loginUsername" name="username" autocomplete="username" required autofocus><label>Password</label><input class="form-control mb-3" type="password" name="password" autocomplete="current-password" required><div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="rememberLogin" name="remember_login" value="1"><label class="form-check-label" for="rememberLogin">Simpan login di perangkat ini</label></div><label for="captchaAnswer">Verifikasi: <?= $captchaA ?> + <?= $captchaB ?> = ?</label><input class="form-control mb-4" id="captchaAnswer" name="captcha_answer" type="number" inputmode="numeric" required><button class="btn btn-primary w-100">Masuk</button><div class="text-center mt-3"><a href="?page=forgot-password">Lupa password?</a></div></form><script>try{const u=document.getElementById('loginUsername'),c=document.getElementById('rememberLogin'),saved=localStorage.getItem('catatmeter_saved_username');if(saved){u.value=saved;c.checked=true}document.getElementById('loginForm').addEventListener('submit',()=>{if(c.checked)localStorage.setItem('catatmeter_saved_username',u.value.trim());else localStorage.removeItem('catatmeter_saved_username')})}catch(e){}</script></div>
  <?php });
 }
 private function forgotPassword():void {
  $this->layout('Lupa Password',function(){ ?>
   <div class="login-card"><h1>Lupa password?</h1><p>Reset password akun dilakukan oleh administrator.</p><div class="alert alert-info">Silakan hubungi administrator aplikasi untuk meminta reset password. Administrator dapat mengubah password melalui menu <strong>Manajemen Pengguna</strong>.</div><a class="btn btn-primary w-100" href="?page=login">Kembali ke login</a></div>
  <?php });
 }
  private function dashboard():void {
   $db=DB::p();$meters=(int)$db->query('SELECT COUNT(*) FROM meters')->fetchColumn();$active=(int)$db->query("SELECT COUNT(*) FROM meters WHERE status='aktif'")->fetchColumn();$broken=(int)$db->query("SELECT COUNT(*) FROM meters WHERE status='rusak'")->fetchColumn();
   $p=(new \DateTimeImmutable('first day of this month'))->modify('-1 month');$q=$db->prepare('SELECT COALESCE(SUM(usage_m3),0) FROM meter_readings WHERE reading_month=? AND reading_year=?');$q->execute([(int)$p->format('n'),(int)$p->format('Y')]);$usage=(float)$q->fetchColumn();
   $recent=$db->query('SELECT r.*,m.code,m.name,u.full_name FROM meter_readings r JOIN meters m ON m.id=r.meter_id JOIN users u ON u.id=r.recorded_by ORDER BY r.created_at DESC LIMIT 8')->fetchAll();
   $charts=$db->query("SELECT CONCAT(reading_year,'-',LPAD(reading_month,2,'0')) period,SUM(usage_m3) total FROM meter_readings GROUP BY period ORDER BY period DESC LIMIT 12")->fetchAll();$charts=array_reverse($charts);
   $this->layout('Dashboard',function()use($meters,$active,$broken,$usage,$recent,$charts){
    echo '<div class="page-heading"><div><h1>Dashboard</h1><p>Pantau pencatatan dan pemakaian meter air.</p></div><a class="btn btn-primary" href="?page=readings">Catat meter</a></div>';
    echo '<div class="row g-3 mb-4">';
    foreach([['Seluruh meter',$meters,'bi-speedometer2'],['Meter aktif',$active,'bi-check-circle'],['Meter rusak',$broken,'bi-exclamation-triangle'],['Pemakaian bulan lalu',number_format($usage,2).' m³','bi-droplet']] as $c){echo '<div class="col-6 col-xl-3"><div class="stat-card"><i class="bi '.Security::e($c[2]).'"></i><div><div class="muted small">'.Security::e($c[0]).'</div><strong>'.Security::e($c[1]).'</strong></div></div></div>';}
    echo '</div><div class="panel mb-4"><h2>Pemakaian 12 bulan terakhir</h2><canvas id="usageChart" height="95"></canvas></div><div class="panel"><h2>Pencatatan terbaru</h2>'.$this->table(['Periode','Kode meter','Nama meter','Pemakaian','Kondisi','Petugas'],array_map(fn($r)=>[$this->month((int)$r['reading_month']).' '.$r['reading_year'],$r['code'],$r['name'],number_format((float)$r['usage_m3'],2).' m³',$r['is_estimated']?'Rusak · estimasi':$r['condition_status'],$r['full_name']],$recent)).'</div>';
    echo '<script>new Chart(document.getElementById("usageChart"),{type:"bar",data:{labels:'.json_encode(array_column($charts,'period')).',datasets:[{label:"m³",data:'.json_encode(array_map('floatval',array_column($charts,'total'))).',backgroundColor:"#3578e5",borderRadius:6}]},options:{plugins:{legend:{display:false}},scales:{y:{beginAtZero:true}}}});</script>';
   });
  }
  private function meters():void {
 $db=DB::p();
 if($_SERVER['REQUEST_METHOD']==='POST'){
  Security::requireAdmin();
  $action=(string)($_POST['action']??'create');
  $id=(int)($_POST['id']??0);
  if($action==='delete'){
   $meterId=(int)($_POST['meter_id']??$id);
   if($meterId<1)throw new \RuntimeException('Meter tidak ditemukan.');
   $q=$db->prepare('SELECT * FROM meters WHERE id=?');$q->execute([$meterId]);$old=$q->fetch();
   if(!$old)throw new \RuntimeException('Meter tidak ditemukan.');
   $q=$db->prepare('SELECT COUNT(*) FROM meter_readings WHERE meter_id=?');$q->execute([$meterId]);
   if((int)$q->fetchColumn()>0)throw new \RuntimeException('Meter memiliki riwayat pencatatan. Ubah status menjadi nonaktif agar riwayat tetap tersimpan.');
   try{$db->prepare('DELETE FROM meters WHERE id=?')->execute([$meterId]);}
   catch(\PDOException $e){
    if($e->getCode()==='23000')throw new \RuntimeException('Meter tidak dapat dihapus karena masih terkait data perbaikan, penggantian, atau tagihan semester. Ubah status menjadi nonaktif.');
    throw $e;
   }
   $db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'meter.delete','meters',$meterId,json_encode(['code'=>$old['code'],'name'=>$old['name']],JSON_UNESCAPED_UNICODE)]);
   header('Location: ?page=meters&deleted=1');return;
  }
  $name=trim((string)($_POST['name']??''));$location=trim((string)($_POST['location']??''));$serial=trim((string)($_POST['serial_number']??''));$installed=trim((string)($_POST['installed_at']??''));$initial=trim((string)($_POST['initial_reading']??'0'));$status=(string)($_POST['status']??'aktif');$note=trim((string)($_POST['note']??''));
  if($name==='')throw new \RuntimeException('Nama meter wajib diisi.');
  if(strlen($name)>120)throw new \RuntimeException('Nama meter maksimal 120 karakter.');
  if(strlen($location)>190)throw new \RuntimeException('Lokasi maksimal 190 karakter.');
  if(strlen($serial)>80)throw new \RuntimeException('Nomor seri maksimal 80 karakter.');
  if(!in_array($status,['aktif','nonaktif','rusak','diganti'],true))throw new \RuntimeException('Status meter tidak valid.');
  if($installed!==''){$dt=\DateTimeImmutable::createFromFormat('!Y-m-d',$installed);if(!$dt||$dt->format('Y-m-d')!==$installed)throw new \RuntimeException('Tanggal pemasangan tidak valid.');}
  $initial=str_replace(',','.',$initial);
  if($initial===''||!is_numeric($initial)||(float)$initial<0)throw new \RuntimeException('Angka meter awal harus berupa angka 0 atau lebih.');
  $initialValue=(float)$initial;$installedVal=$installed===''?null:$installed;
  if($action==='update'){
   if($id<1)throw new \RuntimeException('Meter tidak ditemukan.');
   $q=$db->prepare('SELECT * FROM meters WHERE id=?');$q->execute([$id]);$old=$q->fetch();
   if(!$old)throw new \RuntimeException('Meter tidak ditemukan.');
   $db->prepare('UPDATE meters SET name=?,location=?,serial_number=?,installed_at=?,initial_reading=?,status=?,note=? WHERE id=?')->execute([$name,$location,$serial,$installedVal,$initialValue,$status,$note,$id]);
   $after=['name'=>$name,'location'=>$location,'serial_number'=>$serial,'installed_at'=>$installedVal,'initial_reading'=>$initialValue,'status'=>$status,'note'=>$note];
   $before=['name'=>$old['name'],'location'=>$old['location'],'serial_number'=>$old['serial_number'],'installed_at'=>$old['installed_at'],'initial_reading'=>$old['initial_reading'],'status'=>$old['status'],'note'=>$old['note']];
   $db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'meter.update','meters',$id,json_encode(['before'=>$before,'after'=>$after],JSON_UNESCAPED_UNICODE)]);
   header('Location: ?page=meters&updated=1');return;
  }
  $type=(string)($_POST['meter_type']??'');$size=trim((string)($_POST['size_inch']??''));
  if(!in_array($type,['WM','FM'],true))throw new \RuntimeException('Pilih jenis meter WM (Watermeter) atau FM (Flowmeter).');
  if(!in_array($size,['1/2','1','2','3','4','6','8'],true))throw new \RuntimeException('Ukuran meter tidak valid.');
  $sizeCode=$size==='1/2'?'05':str_pad($size,2,'0',STR_PAD_LEFT);$prefix=$type.$sizeCode;$lockName='meter-code-'.$prefix;
  $lock=$db->prepare('SELECT GET_LOCK(?,10)');$lock->execute([$lockName]);
  if((int)$lock->fetchColumn()!==1)throw new \RuntimeException('Nomor kode sedang digunakan. Coba simpan kembali.');
  try{
   $q=$db->prepare('SELECT code FROM meters WHERE code LIKE ?');$q->execute([$prefix.'-%']);$next=1;
   foreach($q->fetchAll(\PDO::FETCH_COLUMN) as $existing){if(preg_match('/^'.preg_quote($prefix,'/').'-(\d+)$/',$existing,$matches))$next=max($next,(int)$matches[1]+1);}
   $code=$prefix.'-'.str_pad((string)$next,2,'0',STR_PAD_LEFT);
   $db->prepare('INSERT INTO meters(code,name,location,size_inch,serial_number,installed_at,initial_reading,tariff_tda,status,note) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$code,$name,$location,$size,$serial,$installedVal,$initialValue,3900,$status,$note]);
   $newId=(int)$db->lastInsertId();
   $db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'meter.create','meters',$newId,json_encode(['code'=>$code,'name'=>$name,'size_inch'=>$size,'status'=>$status],JSON_UNESCAPED_UNICODE)]);
  }finally{$db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);}
  header('Location: ?page=meters&saved=1');return;
 }
 $rows=$db->query('SELECT * FROM meters ORDER BY code')->fetchAll();
 $nextCodes=[];foreach($rows as $meter){if(preg_match('/^(WM|FM)(\d{2})-(\d+)$/',$meter['code'],$match)){$key=$match[1].$match[2];$nextCodes[$key]=max($nextCodes[$key]??1,(int)$match[3]+1);}}
 $meterData=[];
 foreach($rows as $m)$meterData[(int)$m['id']]=['id'=>(int)$m['id'],'code'=>$m['code'],'name'=>$m['name'],'location'=>$m['location'],'size_inch'=>$m['size_inch'],'serial_number'=>$m['serial_number'],'installed_at'=>$m['installed_at'],'initial_reading'=>$m['initial_reading'],'status'=>$m['status'],'note'=>(string)$m['note']];
 $isAdmin=(Security::user()['role']??'')==='administrator';
 $this->layout('Master Meter',function()use($rows,$meterData,$nextCodes,$isAdmin){
  echo '<div class="page-heading"><div><h1>Master Meter Air</h1><p>Kode otomatis: WM = Watermeter, FM = Flowmeter; dua digit ukuran dan nomor urut.</p></div>'.($isAdmin?'<button type="button" class="btn btn-primary" id="openMeterModal"><i class="bi bi-plus-lg"></i> Tambah Meter</button>':'').'</div>';
  if(isset($_GET['saved']))echo '<div class="alert alert-success">Meter berhasil ditambahkan.</div>';
  if(isset($_GET['updated']))echo '<div class="alert alert-success">Data meter berhasil diperbarui.</div>';
  if(isset($_GET['deleted']))echo '<div class="alert alert-success">Meter berhasil dihapus.</div>';
  $tableRows=[];
  foreach($rows as $m){
   $st=(string)$m['status'];
   $badge=match($st){'aktif'=>'<span class="badge text-bg-success">aktif</span>','rusak'=>'<span class="badge text-bg-warning">rusak</span>','diganti'=>'<span class="badge text-bg-info">diganti</span>',default=>'<span class="badge text-bg-secondary">'.Security::e($st).'</span>'};
   $actions=$isAdmin?'<a href="#" class="btn btn-sm btn-outline-primary me-1 btn-edit-meter" data-id="'.(int)$m['id'].'"><i class="bi bi-pencil"></i> Edit</a><a href="#" class="btn btn-sm btn-outline-danger btn-delete-meter" data-id="'.(int)$m['id'].'"><i class="bi bi-trash"></i> Hapus</a>':'—';
   $tableRows[]=[$m['code'],$m['name'],$m['location'],$m['size_inch'].'"',$m['serial_number'],$badge,$m['initial_reading'],$actions];
  }
  echo '<div class="panel">'.$this->table(['Kode','Nama','Lokasi','Ukuran','Serial','Status','Angka awal','Aksi'],$tableRows).'</div>';
  if($isAdmin){
   echo '<template id="meterFormTpl"><form id="meterForm" class="text-start"><input type="hidden" name="id" value="0">';
   echo '<div id="meterEditInfo" class="row g-3 mb-3 d-none"><div class="col-md-4"><label class="form-label">Kode meter</label><input class="form-control" id="meterEditCode" readonly></div><div class="col-md-4"><label class="form-label">Jenis</label><input class="form-control" id="meterEditType" readonly></div><div class="col-md-4"><label class="form-label">Ukuran (inci)</label><input class="form-control" id="meterEditSize" readonly></div></div>';
   echo '<div id="meterCreateInfo" class="row g-3 mb-3"><div class="col-md-4"><label class="form-label">Jenis meter</label><select class="form-select" name="meter_type" id="meterType" required><option value="WM">WM · Watermeter</option><option value="FM">FM · Flowmeter</option></select></div><div class="col-md-4"><label class="form-label">Ukuran (inci)</label><select class="form-select" name="size_inch" id="meterSize" required>';
   foreach(['1/2','1','2','3','4','6','8'] as $sz)echo '<option value="'.$sz.'">'.$sz.'"</option>';
   echo '</select></div><div class="col-md-4"><label class="form-label">Preview kode</label><input class="form-control" id="codePreview" readonly></div></div>';
   echo '<div class="row g-3"><div class="col-md-6"><label class="form-label">Nama meter</label><input class="form-control" name="name" maxlength="120" required></div><div class="col-md-6"><label class="form-label">Lokasi pemasangan</label><input class="form-control" name="location" maxlength="190"></div><div class="col-md-4"><label class="form-label">Nomor seri</label><input class="form-control" name="serial_number" maxlength="80"></div><div class="col-md-4"><label class="form-label">Tanggal pemasangan</label><input class="form-control" type="date" name="installed_at"></div><div class="col-md-4"><label class="form-label">Angka meter awal</label><input class="form-control" type="number" step="0.01" min="0" name="initial_reading" value="0" required></div><div class="col-md-4"><label class="form-label">Status</label><select class="form-select" name="status"><option value="aktif">aktif</option><option value="nonaktif">nonaktif</option><option value="rusak">rusak</option><option value="diganti">diganti</option></select></div><div class="col-md-8"><label class="form-label">Keterangan</label><input class="form-control" name="note" maxlength="500"></div></div></form></template>';
   echo '<script>window.meterData='.json_encode($meterData,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT).';window.meterNext='.json_encode($nextCodes).';</script>';
   echo <<<'JS'
<script>
(function () {
  const openBtn = document.getElementById('openMeterModal');
  if (!openBtn) return;
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const meters = window.meterData || {};
  const formHtml = document.getElementById('meterFormTpl').innerHTML;
  const nextCodes = window.meterNext || {};
  function submitPost(fields) {
    const form = document.createElement('form');
    form.method = 'post';
    form.action = '?page=meters';
    form.style.display = 'none';
    Object.keys(fields).forEach(function (key) {
      const input = document.createElement('input');
      input.type = 'hidden'; input.name = key; input.value = fields[key];
      form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
  }
  function updateMeterCode() {
    const form = document.getElementById('meterForm');
    if (!form) return;
    const t = form.elements.meter_type.value;
    const s = form.elements.size_inch.value;
    const n = s === '1/2' ? '05' : s.padStart(2, '0');
    const key = t + n;
    const seq = String(nextCodes[key] || 1).padStart(2, '0');
    document.getElementById('codePreview').value = key + '-' + seq;
  }
  function openMeterModal(meter) {
    const editing = !!meter;
    Swal.fire({
      title: editing ? 'Edit Meter' : 'Tambah Meter',
      html: formHtml,
      width: 780,
      showCancelButton: true,
      confirmButtonText: editing ? 'Simpan Perubahan' : 'Simpan Meter',
      cancelButtonText: 'Batal',
      confirmButtonColor: '#1455c0',
      focusConfirm: false,
      didOpen: function () {
        const form = document.getElementById('meterForm');
        const editInfo = document.getElementById('meterEditInfo');
        const createInfo = document.getElementById('meterCreateInfo');
        if (editing) {
          createInfo.classList.add('d-none');
          editInfo.classList.remove('d-none');
          document.getElementById('meterEditCode').value = meter.code || '';
          document.getElementById('meterEditType').value = String(meter.code || '').startsWith('FM') ? 'Flowmeter' : 'Watermeter';
          document.getElementById('meterEditSize').value = meter.size_inch || '';
          form.elements.id.value = meter.id;
          form.elements.name.value = meter.name || '';
          form.elements.location.value = meter.location || '';
          form.elements.serial_number.value = meter.serial_number || '';
          form.elements.installed_at.value = meter.installed_at || '';
          form.elements.initial_reading.value = meter.initial_reading !== null && meter.initial_reading !== undefined ? meter.initial_reading : '0';
          form.elements.status.value = meter.status || 'aktif';
          form.elements.note.value = meter.note || '';
        } else {
          editInfo.classList.add('d-none');
          createInfo.classList.remove('d-none');
          form.elements.id.value = '0';
          form.elements.initial_reading.value = '0';
          form.elements.status.value = 'aktif';
          form.elements.meter_type.addEventListener('change', updateMeterCode);
          form.elements.size_inch.addEventListener('change', updateMeterCode);
          updateMeterCode();
        }
      },
      preConfirm: function () {
        const form = document.getElementById('meterForm');
        if (!form.reportValidity()) return false;
        const data = Object.fromEntries(new FormData(form).entries());
        if (data.name.trim() === '') {
          Swal.showValidationMessage('Nama meter wajib diisi.');
          return false;
        }
        if (String(data.initial_reading).trim() === '' || Number(data.initial_reading) < 0) {
          Swal.showValidationMessage('Angka meter awal harus berupa angka 0 atau lebih.');
          return false;
        }
        return data;
      }
    }).then(function (result) {
      if (!result.isConfirmed || !result.value) return;
      submitPost(Object.assign({}, result.value, {
        _csrf: csrf,
        action: editing ? 'update' : 'create',
        id: editing ? meter.id : 0
      }));
    });
  }
  openBtn.addEventListener('click', function () { openMeterModal(null); });
  document.querySelectorAll('.btn-edit-meter').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      const m = meters[btn.getAttribute('data-id')];
      if (m) openMeterModal(m);
    });
  });
  document.querySelectorAll('.btn-delete-meter').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      const m = meters[btn.getAttribute('data-id')];
      if (!m) return;
      Swal.fire({
        title: 'Hapus Meter?',
        html: 'Meter <strong>' + m.code + '</strong> (' + m.name + ') akan dihapus permanen. Meter yang memiliki riwayat pencatatan tidak dapat dihapus; gunakan status nonaktif.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#dc3545',
        reverseButtons: true
      }).then(function (result) {
        if (result.isConfirmed) submitPost({ _csrf: csrf, action: 'delete', meter_id: m.id, id: m.id });
      });
    });
  });
})();
</script>
JS;
  }
 });
}
private function readings():void {
 $db=DB::p();
 if($_SERVER['REQUEST_METHOD']==='POST'){
  $action=(string)($_POST['action']??'create');
  $id=(int)($_POST['reading_id']??0);
  if($action==='delete-reading'){
   Security::requireAdmin();
   if($id<1)throw new \RuntimeException('Pencatatan tidak ditemukan.');
   $db->beginTransaction();
   try{
    $q=$db->prepare('SELECT r.*,m.initial_reading,m.code,m.name FROM meter_readings r JOIN meters m ON m.id=r.meter_id WHERE r.id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch();
    if(!$old)throw new \RuntimeException('Pencatatan tidak ditemukan.');
    $month=(int)$old['reading_month'];$year=(int)$old['reading_year'];$billYear=$month===12?$year+1:$year;$semester=($month===12||$month<=5)?1:2;
    $q=$db->prepare("SELECT COUNT(*) FROM semester_collective_bills WHERE year=? AND semester=? AND status='finalized'");$q->execute([$billYear,$semester]);
    if($q->fetchColumn())throw new \RuntimeException('Pencatatan tidak dapat dihapus karena tagihan semester sudah difinalisasi.');
    $q=$db->prepare("SELECT current_reading FROM meter_readings WHERE meter_id=? AND id<>? AND (reading_year<? OR (reading_year=? AND reading_month<?)) ORDER BY reading_year DESC,reading_month DESC LIMIT 1");$q->execute([$old['meter_id'],$id,$year,$year,$month]);$prior=$q->fetchColumn();
    $lastCurrent=$prior===false?(float)$old['initial_reading']:(float)$prior;
    $db->prepare('DELETE FROM meter_readings WHERE id=?')->execute([$id]);
    $db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'reading.delete','meter_readings',$id,json_encode(['meter_id'=>$old['meter_id'],'code'=>$old['code'],'name'=>$old['name'],'period'=>sprintf('%04d-%02d',$year,$month),'previous_reading'=>$old['previous_reading'],'current_reading'=>$old['current_reading'],'usage_m3'=>$old['usage_m3'],'condition_status'=>$old['condition_status']],JSON_UNESCAPED_UNICODE)]);
    $this->recalculateFutureReadings($db,(int)$old['meter_id'],$year,$month,$lastCurrent);
    $db->commit();header('Location: ?page=readings&deleted=1');return;
   }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
  }
  if($action==='update-reading'){
   if($id<1)throw new \RuntimeException('Pencatatan tidak ditemukan.');
   $db->beginTransaction();
   try{
    $q=$db->prepare('SELECT r.*,m.initial_reading,m.code,m.name FROM meter_readings r JOIN meters m ON m.id=r.meter_id WHERE r.id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch();
    if(!$old)throw new \RuntimeException('Pencatatan tidak ditemukan.');
    $month=(int)$old['reading_month'];$year=(int)$old['reading_year'];$billYear=$month===12?$year+1:$year;$semester=($month===12||$month<=5)?1:2;
    $q=$db->prepare("SELECT COUNT(*) FROM semester_collective_bills WHERE year=? AND semester=? AND status='finalized'");$q->execute([$billYear,$semester]);
    if($q->fetchColumn())throw new \RuntimeException('Pencatatan tidak dapat diedit karena tagihan semester sudah difinalisasi.');
    $q=$db->prepare("SELECT current_reading FROM meter_readings WHERE meter_id=? AND id<>? AND (reading_year<? OR (reading_year=? AND reading_month<?)) ORDER BY reading_year DESC,reading_month DESC LIMIT 1");$q->execute([$old['meter_id'],$id,$year,$year,$month]);$prior=$q->fetchColumn();
    $previous=$prior===false?(float)$old['initial_reading']:(float)$prior;
    $condition=(string)($_POST['condition']??'');
    if(!in_array($condition,['normal','rusak','tidak_ada'],true))throw new \RuntimeException('Kondisi meter tidak valid.');
    $note=trim((string)($_POST['note']??''));
    $recorded=trim((string)($_POST['recorded_at']??$old['recorded_at']));
    $dt=\DateTimeImmutable::createFromFormat('!Y-m-d',$recorded);
    if(!$dt||$dt->format('Y-m-d')!==$recorded)throw new \RuntimeException('Tanggal pencatatan tidak valid.');
    $current=$previous;$usage=0.0;$estimated=0;$refs=[];
    if($condition==='normal'){
     $raw=str_replace(',','.',trim((string)($_POST['current_reading']??'')));
     if($raw===''||!is_numeric($raw))throw new \RuntimeException('Angka meter sekarang wajib diisi.');
     $current=(float)$raw;$usage=$current-$previous;
     if($usage<0)throw new \RuntimeException('Angka meter sekarang tidak boleh lebih kecil daripada angka sebelumnya.');
    }elseif($condition==='rusak'||$condition==='tidak_ada'){
     $current=$previous;
     if($note==='')throw new \RuntimeException('Keterangan wajib diisi untuk kondisi rusak atau tidak ada pemakaian.');
    }
    $db->prepare('UPDATE meter_readings SET recorded_at=?,previous_reading=?,current_reading=?,usage_m3=?,condition_status=?,is_estimated=?,estimate_refs=?,note=? WHERE id=?')->execute([$recorded,$previous,$current,$usage,$condition,$estimated,json_encode($refs),$note,$id]);
    $after=['recorded_at'=>$recorded,'previous_reading'=>$previous,'current_reading'=>$current,'usage_m3'=>$usage,'condition'=>$condition,'is_estimated'=>$estimated,'note'=>$note];
    $db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'reading.correct','meter_readings',$id,json_encode(['before'=>$old,'after'=>$after],JSON_UNESCAPED_UNICODE)]);
    $this->recalculateFutureReadings($db,(int)$old['meter_id'],$year,$month,$current);
    $db->commit();header('Location: ?page=readings&saved=1');return;
   }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
  }
  $db->beginTransaction();
  try{
   $mid=(int)($_POST['meter_id']??0);$month=(int)($_POST['month']??0);$year=(int)($_POST['year']??0);
   if($month<1||$month>12)throw new \RuntimeException('Bulan pemakaian tidak valid.');
   if($year<2000||$year>2200)throw new \RuntimeException('Tahun pemakaian tidak valid.');
   $recorded=trim((string)($_POST['recorded_at']??''));
   $dt=\DateTimeImmutable::createFromFormat('!Y-m-d',$recorded);
   if(!$dt||$dt->format('Y-m-d')!==$recorded)throw new \RuntimeException('Tanggal pencatatan tidak valid.');
   $period=sprintf('%04d-%02d',$year,$month);
   $billYear=$month===12?$year+1:$year;$semester=($month===12||$month<=5)?1:2;
   $q=$db->prepare("SELECT COUNT(*) FROM semester_collective_bills WHERE year=? AND semester=? AND status='finalized'");$q->execute([$billYear,$semester]);
   if($q->fetchColumn())throw new \RuntimeException('Tagihan semester sudah difinalisasi; pencatatan tidak dapat ditambahkan.');
   $q=$db->prepare('SELECT * FROM meters WHERE id=? FOR UPDATE');$q->execute([$mid]);$m=$q->fetch();
   if(!$m)throw new \RuntimeException('Meter tidak ditemukan.');
   $q=$db->prepare('SELECT COUNT(*) FROM meter_readings WHERE meter_id=? AND reading_year=? AND reading_month=?');$q->execute([$mid,$year,$month]);
   if((int)$q->fetchColumn()>0)throw new \RuntimeException('Pencatatan untuk meter dan periode ini sudah ada. Gunakan tombol Edit pada daftar.');
   $q=$db->prepare("SELECT current_reading FROM meter_readings WHERE meter_id=? AND CONCAT(reading_year,'-',LPAD(reading_month,2,'0'))<? ORDER BY reading_year DESC,reading_month DESC LIMIT 1");$q->execute([$mid,$period]);$x=$q->fetchColumn();
   $prev=$x===false?(float)$m['initial_reading']:(float)$x;
   $kind=(string)($_POST['condition']??'');
   if(!in_array($kind,['normal','rusak','tidak_ada'],true))throw new \RuntimeException('Kondisi tidak valid.');
   $note=trim((string)($_POST['note']??''));
   $current=$prev;$usage=0.0;$est=0;$refs=[];
   if($kind==='normal'){
    $raw=str_replace(',','.',trim((string)($_POST['current_reading']??'')));
    if($raw===''||!is_numeric($raw))throw new \RuntimeException('Angka meter sekarang wajib diisi.');
    $current=(float)$raw;$usage=$current-$prev;
    if($usage<0)throw new \RuntimeException('Angka sekarang lebih kecil dari sebelumnya.');
   }elseif($kind==='rusak'||$kind==='tidak_ada'){
    $current=$prev;
    if($note==='')throw new \RuntimeException('Keterangan wajib diisi untuk kondisi rusak atau tidak ada pemakaian.');
   }
   $q=$db->prepare('SELECT rate,factor_percent,contribution_percent FROM tariff_settings WHERE effective_from<=? ORDER BY effective_from DESC LIMIT 1');$q->execute([$period.'-01']);$tariff=$q->fetch();
   $rate=$tariff===false?(float)$m['tariff_tda']:(float)$tariff['rate'];$factor=$tariff===false?80.0:(float)$tariff['factor_percent'];$contribution=$tariff===false?15.0:(float)$tariff['contribution_percent'];
   $q=$db->prepare('INSERT INTO meter_readings(meter_id,reading_month,reading_year,recorded_at,previous_reading,current_reading,usage_m3,condition_status,is_estimated,estimate_refs,tariff_tda,factor_percent,contribution_percent,recorded_by,note,client_uuid) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
   $q->execute([$mid,$month,$year,$recorded,$prev,$current,$usage,$kind,$est,json_encode($refs),(float)$rate,$factor,$contribution,(int)Security::user()['id'],$note,((trim((string)($_POST['client_uuid']??''))==='')?null:trim((string)$_POST['client_uuid']))]);
   $newId=(int)$db->lastInsertId();
   $db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'reading.create','meter_readings',$newId,json_encode(['meter_id'=>$mid,'period'=>$period,'usage'=>$usage],JSON_UNESCAPED_UNICODE)]);
   $db->commit();header('Location: ?page=readings&saved=1');return;
  }catch(\Throwable $e){
   if($db->inTransaction())$db->rollBack();
   if($e instanceof \PDOException&&$e->getCode()==='23000'){
    if(str_contains($e->getMessage(),'uq_meter_period'))throw new \RuntimeException('Pencatatan untuk meter dan periode ini sudah ada. Gunakan tombol Edit pada daftar.');
    throw new \RuntimeException('Data pencatatan duplikat. Muat ulang halaman lalu coba lagi.');
   }
   throw $e;
  }
 }
 $meters=$db->query("SELECT * FROM meters WHERE status IN ('aktif','rusak') ORDER BY code")->fetchAll();
 $p=(new \DateTimeImmutable('first day of this month'))->modify('-1 month');
 $rows=$db->query('SELECT r.*,m.code,m.name,u.full_name FROM meter_readings r JOIN meters m ON m.id=r.meter_id JOIN users u ON u.id=r.recorded_by ORDER BY r.reading_year DESC,r.reading_month DESC,m.code')->fetchAll();
 $finalizedSemesters=[];foreach($db->query("SELECT year,semester FROM semester_collective_bills WHERE status='finalized'") as $bill)$finalizedSemesters[(int)$bill['year'].'-'.(int)$bill['semester']]=true;
 $readingData=[];$meterHistory=[];
 foreach($meters as $m)$meterHistory[(int)$m['id']]=['initial'=>(float)$m['initial_reading'],'readings'=>[]];
 foreach($rows as $r){$readingData[(int)$r['id']]=['id'=>(int)$r['id'],'meter_id'=>(int)$r['meter_id'],'month'=>(int)$r['reading_month'],'year'=>(int)$r['reading_year'],'code'=>$r['code'],'name'=>$r['name'],'period'=>$this->month((int)$r['reading_month']).' '.$r['reading_year'],'recorded_at'=>$r['recorded_at'],'condition_status'=>$r['condition_status'],'current_reading'=>$r['current_reading'],'previous_reading'=>$r['previous_reading'],'note'=>(string)$r['note'],'is_estimated'=>(int)$r['is_estimated']];if(isset($meterHistory[(int)$r['meter_id']]))$meterHistory[(int)$r['meter_id']]['readings'][]=['year'=>(int)$r['reading_year'],'month'=>(int)$r['reading_month'],'current'=>(float)$r['current_reading']];}
 $isAdmin=(Security::user()['role']??'')==='administrator';
 $this->layout('Pencatatan Bulanan',function()use($meters,$p,$rows,$readingData,$meterHistory,$finalizedSemesters,$isAdmin){
  echo '<div class="page-heading"><div><h1>Pencatatan Bulanan</h1><p>Catat pembacaan meter bulanan. Tambah, edit, dan hapus pencatatan melalui modal.</p></div><div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-primary" href="?page=import"><i class="bi bi-upload"></i> Import CSV</a><button type="button" class="btn btn-primary" id="openReadingModal"><i class="bi bi-plus-lg"></i> Catat Meter</button></div></div>';
  if(isset($_GET['saved']))echo '<div class="alert alert-success">Pencatatan berhasil disimpan.</div>';
  if(isset($_GET['deleted']))echo '<div class="alert alert-success">Pencatatan berhasil dihapus.</div>';
  if(!$rows){
   echo '<div class="panel"><p class="mb-3">Belum ada pencatatan meter tersimpan.</p><button type="button" class="btn btn-primary" onclick="document.getElementById(\'openReadingModal\').click()">Buat pencatatan pertama</button></div>';
  }else{
   $tableRows=[];$rowStatuses=[];
   foreach($rows as $r){
    $cond=$r['is_estimated']?'Estimasi rusak':match($r['condition_status']){'normal'=>'Normal','rusak'=>'Rusak','tidak_ada'=>'Tidak ada pemakaian','penggantian'=>'Penggantian',default=>(string)$r['condition_status']};
    $month=(int)$r['reading_month'];$readingYear=(int)$r['reading_year'];$billYear=$month===12?$readingYear+1:$readingYear;$semester=($month===12||$month<=5)?1:2;$isFinalized=isset($finalizedSemesters[$billYear.'-'.$semester]);$status=$isFinalized?'<span class="badge text-bg-success">Sudah difinalisasi</span>':'<span class="badge text-bg-secondary">Draft</span>';$rowStatuses[]=$status;
    $actions=$isFinalized?'<span class="badge text-bg-secondary">Terkunci</span>':'<a href="#" class="btn btn-sm btn-outline-primary me-1 btn-edit-reading" data-id="'.(int)$r['id'].'"><i class="bi bi-pencil"></i> Edit</a>';
    if($isAdmin&&!$isFinalized)$actions.='<a href="#" class="btn btn-sm btn-outline-danger btn-delete-reading" data-id="'.(int)$r['id'].'"><i class="bi bi-trash"></i> Hapus</a>';
    $tableRows[]=[$this->month((int)$r['reading_month']).' '.$r['reading_year'],$r['code'],$r['name'],number_format((float)$r['previous_reading'],2),number_format((float)$r['current_reading'],2),number_format((float)$r['usage_m3'],2).' m³',$cond,$r['full_name'],$actions];
   }
   foreach($tableRows as $rowIndex=>&$tableRow)array_splice($tableRow,7,0,[$rowStatuses[$rowIndex]]);unset($tableRow);
   echo '<div class="panel">'.$this->table(['Periode','Kode','Meter','Angka sebelumnya','Angka sekarang','Pemakaian','Kondisi','Status','Petugas','Aksi'],$tableRows).'</div>';
  }
  echo '<template id="readingFormTpl"><form id="readingForm" class="text-start" onsubmit="return false"><input type="hidden" name="client_uuid" id="client_uuid">';
  echo '<div id="readingEditInfo" class="reading-info mb-3 d-none"><div class="fw-semibold" id="readingInfoMeter"></div><div class="small text-muted" id="readingInfoPeriod"></div></div>';
  echo '<div id="readingCreateInfo" class="row g-3 mb-3"><div class="col-md-5"><label class="form-label">Meter</label><select required name="meter_id" class="form-select"><option value="">Pilih meter</option>';
  foreach($meters as $m)echo '<option value="'.(int)$m['id'].'">'.Security::e($m['code'].' · '.$m['name'].' · '.$m['size_inch'].' inci').'</option>';
  echo '</select></div><div class="col-6 col-md-4"><label class="form-label">Bulan pemakaian</label><select name="month" class="form-select">';
  for($n=1;$n<=12;$n++)echo '<option value="'.$n.'" '.((int)$p->format('n')===$n?'selected':'').'>'.$this->month($n).'</option>';
  echo '</select></div><div class="col-6 col-md-3"><label class="form-label">Tahun</label><input name="year" type="number" min="2000" max="2200" class="form-control" value="'.$p->format('Y').'" required></div></div>';
  echo '<div class="row g-3"><div class="col-md-6"><label class="form-label">Tanggal pencatatan</label><input name="recorded_at" type="date" class="form-control" value="'.date('Y-m-d').'" required></div><div class="col-md-6"><label class="form-label">Kondisi meter</label><select name="condition" id="condition" class="form-select"><option value="normal">Normal</option><option value="rusak">Rusak</option><option value="tidak_ada">Tidak ada pemakaian</option></select></div><div class="col-md-6"><label class="form-label">Angka meter yang lalu</label><input type="text" id="selectedPreviousReading" class="form-control" value="" readonly></div><div class="col-md-6" id="currentWrap"><label class="form-label">Angka meter sekarang</label><input name="current_reading" type="number" step="0.01" min="0" class="form-control" required></div><div class="col-12"><label class="form-label">Keterangan / alasan</label><textarea name="note" class="form-control" rows="2"></textarea><div class="form-text" id="readingConditionHelp"></div></div></div></form></template>';
  echo '<script>window.readingData='.json_encode($readingData,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT).';window.meterHistory='.json_encode($meterHistory,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT).';</script>';
  echo <<<'JS'
<script>
(function () {
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const readings = window.readingData || {};
  const meterHistory = window.meterHistory || {};
  const formHtml = document.getElementById('readingFormTpl').innerHTML;
  function submitPost(fields) {
    const form = document.createElement('form');
    form.method = 'post';
    form.action = '?page=readings';
    form.style.display = 'none';
    Object.keys(fields).forEach(function (key) {
      const input = document.createElement('input');
      input.type = 'hidden'; input.name = key; input.value = fields[key];
      form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
  }
  function makeUuid() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
      const r = Math.random() * 16 | 0, v = c === 'x' ? r : (r & 0x3 | 0x8);
      return v.toString(16);
    });
  }
  function updateSelectedPreviousReading(form) {
    const meterId = form.elements.meter_id && form.elements.meter_id.value;
    const display = document.getElementById('selectedPreviousReading');
    if (!display) return;
    if (!meterId || !meterHistory[meterId]) { display.value = ''; return; }
    const year = Number(form.elements.year.value), month = Number(form.elements.month.value), target = year * 12 + month;
    let value = Number(meterHistory[meterId].initial || 0), bestPeriod = -1;
    (meterHistory[meterId].readings || []).forEach(function (item) {
      const period = item.year * 12 + item.month;
      if (period < target && period > bestPeriod) { bestPeriod = period; value = Number(item.current); }
    });
    const periodLabel = bestPeriod < 0 ? 'angka awal' : Math.floor((bestPeriod - 1) / 12) + '/' + (((bestPeriod - 1) % 12) + 1);
    display.value = value.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function updateAvailableMeters(form) {
    const select = form.elements.meter_id;
    if (!select || !form.elements.year || !form.elements.month) return;
    const year = Number(form.elements.year.value), month = Number(form.elements.month.value);
    let selectedUnavailable = false;
    Array.from(select.options).forEach(function (option) {
      if (!option.value) return;
      const history = meterHistory[option.value];
      const exists = !!history && (history.readings || []).some(function (item) { return item.year === year && item.month === month; });
      option.hidden = exists;
      option.disabled = exists;
      if (exists && option.selected) selectedUnavailable = true;
    });
    if (selectedUnavailable) select.value = '';
  }
  function updateReadingCondition(form) {
    const cond = form.elements.condition.value;
    const wrap = document.getElementById('currentWrap');
    const help = document.getElementById('readingConditionHelp');
    const input = form.elements.current_reading;
    if (cond === 'normal') {
      wrap.classList.remove('d-none');
      input.required = true;
      help.textContent = 'Pemakaian dihitung dari selisih angka sekarang dengan angka sebelumnya.';
    } else if (cond === 'rusak') {
      wrap.classList.add('d-none');
      input.required = false;
      help.textContent = 'Pemakaian dicatat 0 m³ tanpa estimasi; angka aktual tidak berubah. Tuliskan keterangan.';
    } else {
      wrap.classList.add('d-none');
      input.required = false;
      help.textContent = 'Pemakaian 0 m³. Tuliskan alasan pada keterangan.';
    }
  }
  function openReadingModal(reading) {
    const editing = !!reading;
    Swal.fire({
      title: editing ? 'Edit Pencatatan' : 'Catat Meter',
      html: formHtml,
      width: 720,
      showCancelButton: true,
      confirmButtonText: editing ? 'Simpan Koreksi' : 'Simpan Pencatatan',
      cancelButtonText: 'Batal',
      confirmButtonColor: '#1455c0',
      focusConfirm: false,
      didOpen: function () {
        const form = document.getElementById('readingForm');
        const createInfo = document.getElementById('readingCreateInfo');
        const editInfo = document.getElementById('readingEditInfo');
        if (editing) {
          createInfo.classList.add('d-none');
          editInfo.classList.remove('d-none');
          form.elements.meter_id.disabled = true;
          form.elements.month.disabled = true;
          form.elements.year.disabled = true;
          document.getElementById('readingInfoMeter').textContent = reading.code + ' · ' + reading.name;
          document.getElementById('readingInfoPeriod').textContent = 'Periode ' + reading.period;
          document.getElementById('selectedPreviousReading').value = Number(reading.previous_reading).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
          form.elements.recorded_at.value = reading.recorded_at || '';
          form.elements.condition.value = (reading.condition_status === 'rusak' || reading.condition_status === 'tidak_ada') ? reading.condition_status : 'normal';
          form.elements.current_reading.value = reading.current_reading !== null && reading.current_reading !== undefined ? reading.current_reading : '';
          form.elements.note.value = reading.note || '';
        } else {
          editInfo.classList.add('d-none');
          createInfo.classList.remove('d-none');
          form.elements.client_uuid.value = makeUuid();
          ['meter_id', 'month', 'year'].forEach(function (name) { form.elements[name].addEventListener('change', function () { updateAvailableMeters(form); updateSelectedPreviousReading(form); }); });
          updateAvailableMeters(form);
          updateSelectedPreviousReading(form);
        }
        form.elements.condition.addEventListener('change', function () { updateReadingCondition(form); });
        updateReadingCondition(form);
      },
      preConfirm: function () {
        const form = document.getElementById('readingForm');
        if (!form.reportValidity()) return false;
        const data = Object.fromEntries(new FormData(form).entries());
        if (!editing) {
          if (!data.meter_id) { Swal.showValidationMessage('Pilih meter terlebih dahulu.'); return false; }
          const m = Number(data.month), y = Number(data.year);
          if (!Number.isInteger(m) || m < 1 || m > 12) { Swal.showValidationMessage('Bulan pemakaian tidak valid.'); return false; }
          if (!Number.isInteger(y) || y < 2000 || y > 2200) { Swal.showValidationMessage('Tahun pemakaian tidak valid.'); return false; }
        }
        if (data.condition === 'normal') {
          if (String(data.current_reading).trim() === '' || Number(data.current_reading) < 0) {
            Swal.showValidationMessage('Angka meter sekarang wajib diisi dan tidak boleh negatif.');
            return false;
          }
        }
        if ((data.condition === 'rusak' || data.condition === 'tidak_ada') && data.note.trim() === '') {
          Swal.showValidationMessage('Keterangan wajib diisi untuk kondisi rusak atau tidak ada pemakaian.');
          return false;
        }
        return data;
      }
    }).then(function (result) {
      if (!result.isConfirmed || !result.value) return;
      const fields = Object.assign({}, result.value, { _csrf: csrf });
      if (editing) {
        fields.action = 'update-reading';
        fields.reading_id = reading.id;
        submitPost(fields);
        return;
      }
      fields.action = 'create';
      fields.client_uuid = fields.client_uuid || makeUuid();
      if (!navigator.onLine && typeof window.catatmeterQueueReading === 'function') {
        window.catatmeterQueueReading(fields).then(function () {
          Swal.fire({ icon: 'info', title: 'Disimpan di perangkat', text: 'Pencatatan akan dikirim saat koneksi kembali.' });
        }).catch(function (err) {
          Swal.fire({ icon: 'error', title: 'Gagal menyimpan offline', text: err.message || String(err) });
        });
        return;
      }
      submitPost(fields);
    });
  }
  const openBtn = document.getElementById('openReadingModal');
  if (openBtn) openBtn.addEventListener('click', function () { openReadingModal(null); });
  document.querySelectorAll('.btn-edit-reading').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      const r = readings[btn.getAttribute('data-id')];
      if (r) openReadingModal(r);
    });
  });
  document.querySelectorAll('.btn-delete-reading').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      const r = readings[btn.getAttribute('data-id')];
      if (!r) return;
      Swal.fire({
        title: 'Hapus Pencatatan?',
        html: 'Pencatatan <strong>' + r.code + ' · ' + r.period + '</strong> akan dihapus permanen. Pencatatan berikutnya pada meter yang sama akan dihitung ulang.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#dc3545',
        reverseButtons: true
      }).then(function (result) {
        if (result.isConfirmed) submitPost({ _csrf: csrf, action: 'delete-reading', reading_id: r.id });
      });
    });
  });
})();
</script>
JS;
 });
}
private function importReadingsPage():void {
  if(isset($_GET['template'])){$this->downloadReadingTemplate();return;}
  $errors=[];$imported=max(0,(int)($_GET['imported']??0));
  if($_SERVER['REQUEST_METHOD']==='POST'){
   $result=$this->importReadings();
   if($result['errors']===[]){header('Location: ?page=import&imported='.$result['inserted']);return;}
   $errors=$result['errors'];
  }
  $this->layout('Import Pencatatan Bulanan',function()use($errors,$imported){
   echo '<div class="page-heading"><div><h1>Import Pencatatan Bulanan</h1><p>Unggah banyak pencatatan sekaligus dari file CSV.</p></div><a class="btn btn-outline-primary" href="?page=readings">Kembali ke Pencatatan</a></div>';
   if($imported>0)echo '<div class="alert alert-success">Berhasil mengimpor '.$imported.' pencatatan. <a href="?page=readings">Lihat pencatatan</a></div>';
   if($errors){echo '<div class="alert alert-danger"><strong>Import dibatalkan, tidak ada data yang disimpan.</strong><ul class="mb-0 mt-2">';foreach($errors as $err)echo '<li>'.Security::e($err).'</li>';echo '</ul></div>';}
   echo '<div class="panel mb-4"><h2>1. Unduh format import</h2><p class="mb-3">Gunakan file CSV dengan baris header dan pemisah koma atau titik koma. Hapus baris contoh pada template sebelum mengunggah data asli.</p><a class="btn btn-outline-primary mb-3" href="?page=import&template=1"><i class="bi bi-download"></i> Unduh template CSV</a>';
   echo $this->table(['Kolom','Wajib','Keterangan'],[
    ['kode_meter','Ya','Kode meter yang terdaftar di Master Meter Air, contoh WM02-01.'],
    ['bulan','Ya','Angka 1–12 atau nama bulan Indonesia (Januari–Desember).'],
    ['tahun','Ya','Empat digit tahun, contoh 2026.'],
    ['tanggal_pencatatan','Ya','Tanggal pembacaan dengan format YYYY-MM-DD.'],
    ['kondisi','Ya','normal, rusak, atau tidak_ada.'],
    ['angka_meter','Ya untuk normal','Angka meter sekarang; diabaikan untuk rusak dan tidak_ada.'],
    ['keterangan','Ya untuk tidak_ada','Alasan tidak ada pemakaian; opsional untuk kondisi lain.'],
    ['client_uuid','Tidak','UUID unik opsional untuk mencegah duplikasi.'],
   ]);
   echo '<p class="muted small mb-0 mt-2">Periode meter tidak boleh duplikat dan tarif mengikuti Pengaturan Tarif pada periode tersebut. Import bersifat atomik: jika ada satu baris galat, seluruh file dibatalkan.</p></div>';
   echo '<div class="panel"><h2>2. Unggah file CSV</h2><form method="post" enctype="multipart/form-data" class="row g-3">'.$this->token().'<input type="hidden" name="action" value="import"><div class="col-md-6"><label>File CSV</label><input class="form-control" type="file" name="import_file" accept=".csv,text/csv" required></div><div class="col-12"><button class="btn btn-primary"><i class="bi bi-upload"></i> Import pencatatan</button></div></form><p class="muted small mb-0 mt-2">Ukuran maksimal 2 MB dan 5.000 baris per file. Baris dengan periode yang sudah tercatat akan ditolak.</p></div>';
  });
 }
 private function downloadReadingTemplate():void {
  $file=__DIR__.'/../../database/template_pencatatan.csv';
  header('Content-Type: text/csv; charset=UTF-8');
  header('Content-Disposition: attachment; filename="template_pencatatan.csv"');
  header('Cache-Control: no-store');
  echo "\xEF\xBB\xBF";
  if(is_file($file)){readfile($file);return;}
  $out=fopen('php://output','w');
  fputcsv($out,['kode_meter','bulan','tahun','tanggal_pencatatan','kondisi','angka_meter','keterangan','client_uuid'],',','"','');
  fclose($out);
 }
 private function importReadings():array {
  $file=$_FILES['import_file']??null;
  if(!$file||(int)($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return ['errors'=>['File import wajib dipilih.'],'inserted'=>0];
  if((int)$file['error']!==UPLOAD_ERR_OK)return ['errors'=>['Gagal mengunggah file (kode '.((int)$file['error']).').'],'inserted'=>0];
  if((int)$file['size']>2*1024*1024)return ['errors'=>['Ukuran file maksimal 2 MB.'],'inserted'=>0];
  $ext=strtolower(pathinfo((string)$file['name'],PATHINFO_EXTENSION));
  if(!in_array($ext,['csv','txt'],true))return ['errors'=>['Format file harus CSV (.csv).'],'inserted'=>0];
  $fh=fopen($file['tmp_name'],'rb');
  if(!$fh)return ['errors'=>['File tidak dapat dibaca.'],'inserted'=>0];
  $first=fgets($fh);
  if($first===false){fclose($fh);return ['errors'=>['File kosong.'],'inserted'=>0];}
  $first=preg_replace('/^\xEF\xBB\xBF/','',$first);
  $delim=substr_count($first,';')>substr_count($first,',')?';':',';
  rewind($fh);
  $header=fgetcsv($fh,0,$delim,'"','');
  if(!is_array($header)||$header===[]){fclose($fh);return ['errors'=>['Baris header tidak ditemukan.'],'inserted'=>0];}
  if(isset($header[0]))$header[0]=preg_replace('/^\xEF\xBB\xBF/','',(string)$header[0]);
  $aliases=['kode'=>'kode_meter','meter'=>'kode_meter','kode_meter'=>'kode_meter','bulan'=>'bulan','tahun'=>'tahun','tanggal'=>'tanggal_pencatatan','tanggal_pencatatan'=>'tanggal_pencatatan','kondisi'=>'kondisi','angka'=>'angka_meter','angka_meter'=>'angka_meter','keterangan'=>'keterangan','catatan'=>'keterangan','note'=>'keterangan','client_uuid'=>'client_uuid','uuid'=>'client_uuid'];
  $map=[];
  foreach($header as $i=>$h){$key=strtolower(trim(preg_replace('/\s+/','_',(string)$h)));if(isset($aliases[$key]))$map[$aliases[$key]]=$i;}
  $missing=array_values(array_diff(['kode_meter','bulan','tahun','tanggal_pencatatan','kondisi','angka_meter'],array_keys($map)));
  if($missing){fclose($fh);return ['errors'=>['Kolom wajib tidak ditemukan pada header: '.implode(', ',$missing).'.'],'inserted'=>0];}
  $months=['januari'=>1,'jan'=>1,'februari'=>2,'feb'=>2,'maret'=>3,'mar'=>3,'april'=>4,'apr'=>4,'mei'=>5,'juni'=>6,'jun'=>6,'juli'=>7,'jul'=>7,'agustus'=>8,'agu'=>8,'ags'=>8,'september'=>9,'sep'=>9,'oktober'=>10,'okt'=>10,'november'=>11,'nov'=>11,'desember'=>12,'des'=>12];
  $rows=[];$errors=[];$line=1;
  while(($data=fgetcsv($fh,0,$delim,'"',''))!==false){
   $line++;
   $allBlank=true;foreach($data as $c){if(trim((string)$c)!==''){$allBlank=false;break;}}
   if($allBlank)continue;
   $get=function(string $k)use($data,$map):string{return isset($map[$k],$data[$map[$k]])?trim((string)$data[$map[$k]]):'';};
   $code=strtoupper($get('kode_meter'));
   $monthRaw=strtolower($get('bulan'));
   $month=is_numeric($monthRaw)?(int)$monthRaw:($months[$monthRaw]??0);
   $yearRaw=$get('tahun');
   $year=ctype_digit($yearRaw)?(int)$yearRaw:0;
   $date=$get('tanggal_pencatatan');
   $cond=strtolower(preg_replace('/[\s\-]+/','_',$get('kondisi')));
   $angkaRaw=$get('angka_meter');
   if($delim===';'&&str_contains($angkaRaw,','))$angkaRaw=str_replace(',','.',$angkaRaw);
   $note=$get('keterangan');
   $uuid=strtolower($get('client_uuid'));
   $rowErrors=[];
   if($code==='')$rowErrors[]='kode_meter wajib diisi';
   if($month<1||$month>12)$rowErrors[]='bulan harus 1-12 atau nama bulan Indonesia';
   if($year<2000||$year>2200)$rowErrors[]='tahun harus antara 2000 dan 2200';
   $dt=$date===''?false:\DateTimeImmutable::createFromFormat('!Y-m-d',$date);
   if(!$dt||$dt->format('Y-m-d')!==$date)$rowErrors[]='tanggal_pencatatan harus format YYYY-MM-DD';
   if(!in_array($cond,['normal','rusak','tidak_ada'],true))$rowErrors[]='kondisi harus normal, rusak, atau tidak_ada';
   if($cond==='normal'&&($angkaRaw===''||!is_numeric($angkaRaw)||(float)$angkaRaw<0))$rowErrors[]='angka_meter wajib berupa angka >= 0 untuk kondisi normal';
   if(in_array($cond,['rusak','tidak_ada'],true)&&$note==='')$rowErrors[]='keterangan wajib diisi untuk kondisi rusak atau tidak_ada';
   if($uuid!==''&&!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',$uuid))$rowErrors[]='client_uuid tidak valid';
   if($rowErrors){foreach($rowErrors as $e)$errors[]='Baris '.$line.': '.$e.'.';continue;}
   $rows[]=['line'=>$line,'code'=>$code,'month'=>$month,'year'=>$year,'date'=>$date,'condition'=>$cond,'current'=>(float)$angkaRaw,'note'=>$note,'uuid'=>$uuid];
   if(count($rows)>5000){fclose($fh);return ['errors'=>['Maksimal 5000 baris per import.'],'inserted'=>0];}
  }
  fclose($fh);
  if(!$rows&&!$errors)return ['errors'=>['Tidak ada baris data pada file.'],'inserted'=>0];
  if($errors)return ['errors'=>array_slice($errors,0,100),'inserted'=>0];
  usort($rows,function(array $a,array $b):int{$c=strcmp($a['code'],$b['code']);return $c!==0?$c:($a['year']<=>$b['year']?:($a['month']<=>$b['month']?:$a['line']<=>$b['line']));});
  $db=DB::p();$db->beginTransaction();
  try{
   $meterStmt=$db->prepare('SELECT * FROM meters WHERE UPPER(code)=? LIMIT 1');
   $existingStmt=$db->prepare('SELECT id FROM meter_readings WHERE meter_id=? AND reading_year=? AND reading_month=?');
   $uuidStmt=$db->prepare('SELECT id FROM meter_readings WHERE client_uuid=?');
   $prevStmt=$db->prepare("SELECT current_reading FROM meter_readings WHERE meter_id=? AND CONCAT(reading_year,'-',LPAD(reading_month,2,'0'))<? ORDER BY reading_year DESC,reading_month DESC LIMIT 1");
   $finalizedStmt=$db->prepare("SELECT COUNT(*) FROM semester_collective_bills WHERE year=? AND semester=? AND status='finalized'");
   $tariffStmt=$db->prepare('SELECT rate,factor_percent,contribution_percent FROM tariff_settings WHERE effective_from<=? ORDER BY effective_from DESC LIMIT 1');
   $ins=$db->prepare('INSERT INTO meter_readings(meter_id,reading_month,reading_year,recorded_at,previous_reading,current_reading,usage_m3,condition_status,is_estimated,estimate_refs,tariff_tda,factor_percent,contribution_percent,recorded_by,note,client_uuid) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
   $log=$db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)');
   $seenPeriod=[];$seenUuid=[];$inserted=0;$userId=(int)Security::user()['id'];
   foreach($rows as $r){
    $prefix='Baris '.$r['line'].' ('.$r['code'].' '.$r['month'].'/'.$r['year'].'): ';
    $meterStmt->execute([$r['code']]);$meter=$meterStmt->fetch();
    if(!$meter){$errors[]=$prefix.'kode meter tidak ditemukan.';continue;}
    $periodKey=$meter['id'].'-'.$r['year'].'-'.$r['month'];
    if(isset($seenPeriod[$periodKey])){$errors[]=$prefix.'periode duplikat di dalam file.';continue;}
    $existingStmt->execute([$meter['id'],$r['year'],$r['month']]);
    if($existingStmt->fetchColumn()){$errors[]=$prefix.'pencatatan untuk periode ini sudah ada.';continue;}
    if($r['uuid']!==''){
     if(isset($seenUuid[$r['uuid']])){$errors[]=$prefix.'client_uuid duplikat di dalam file.';continue;}
     $uuidStmt->execute([$r['uuid']]);
     if($uuidStmt->fetchColumn()){$errors[]=$prefix.'client_uuid sudah digunakan.';continue;}
    }
    $period=sprintf('%04d-%02d',$r['year'],$r['month']);
    $billYear=(int)$r['month']===12?(int)$r['year']+1:(int)$r['year'];$semester=((int)$r['month']===12||(int)$r['month']<=5)?1:2;$finalizedStmt->execute([$billYear,$semester]);if($finalizedStmt->fetchColumn()){$errors[]=$prefix.'semester sudah difinalisasi; catatan bulanan terkunci.';continue;}
    $prevStmt->execute([$meter['id'],$period]);$prevValue=$prevStmt->fetchColumn();
    $prev=$prevValue===false?(float)$meter['initial_reading']:(float)$prevValue;
    $current=$prev;$usage=0.0;$est=0;$refs=[];
    if($r['condition']==='normal'){
     $current=$r['current'];$usage=round($current-$prev,2);
     if($usage<0){$errors[]=$prefix.'angka_meter lebih kecil dari angka sebelumnya ('.$prev.').';continue;}
    }else{$current=$prev;}
    $tariffStmt->execute([$period.'-01']);$tariff=$tariffStmt->fetch();
    $rate=$tariff===false?(float)$meter['tariff_tda']:(float)$tariff['rate'];
    $factor=$tariff===false?80.0:(float)$tariff['factor_percent'];
    $contribution=$tariff===false?15.0:(float)$tariff['contribution_percent'];
    $ins->execute([$meter['id'],$r['month'],$r['year'],$r['date'],$prev,$current,$usage,$r['condition'],$est,json_encode($refs),$rate,$factor,$contribution,$userId,$r['note'],$r['uuid']===''?null:$r['uuid']]);
    $id=(int)$db->lastInsertId();
    $log->execute([$userId,'reading.import','meter_readings',$id,json_encode(['usage'=>$usage,'period'=>$period,'line'=>$r['line']],JSON_UNESCAPED_UNICODE)]);
    $seenPeriod[$periodKey]=true;if($r['uuid']!=='')$seenUuid[$r['uuid']]=true;$inserted++;
   }
   if($errors){$db->rollBack();return ['errors'=>array_slice($errors,0,100),'inserted'=>0];}
   $db->commit();return ['errors'=>[],'inserted'=>$inserted];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();return ['errors'=>[$e->getMessage()],'inserted'=>0];}
 }
 private function history():void {
 $db=DB::p();
 if($_SERVER['REQUEST_METHOD']==='POST'){
  $action=(string)($_POST['action']??'');
  $id=(int)($_POST['reading_id']??0);
  if($action==='delete-reading'){
   Security::requireAdmin();
   if($id<1)throw new \RuntimeException('Pencatatan tidak ditemukan.');
   $db->beginTransaction();
   try{
    $q=$db->prepare('SELECT r.*,m.initial_reading,m.code,m.name FROM meter_readings r JOIN meters m ON m.id=r.meter_id WHERE r.id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch();
    if(!$old)throw new \RuntimeException('Pencatatan tidak ditemukan.');
    $month=(int)$old['reading_month'];$year=(int)$old['reading_year'];$billYear=$month===12?$year+1:$year;$semester=($month===12||$month<=5)?1:2;
    $q=$db->prepare("SELECT COUNT(*) FROM semester_collective_bills WHERE year=? AND semester=? AND status='finalized'");$q->execute([$billYear,$semester]);
    if($q->fetchColumn())throw new \RuntimeException('Pencatatan tidak dapat dihapus karena tagihan semester sudah difinalisasi.');
    $q=$db->prepare("SELECT current_reading FROM meter_readings WHERE meter_id=? AND id<>? AND (reading_year<? OR (reading_year=? AND reading_month<?)) ORDER BY reading_year DESC,reading_month DESC LIMIT 1");$q->execute([$old['meter_id'],$id,$year,$year,$month]);$prior=$q->fetchColumn();
    $lastCurrent=$prior===false?(float)$old['initial_reading']:(float)$prior;
    $db->prepare('DELETE FROM meter_readings WHERE id=?')->execute([$id]);
    $db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'reading.delete','meter_readings',$id,json_encode(['meter_id'=>$old['meter_id'],'code'=>$old['code'],'name'=>$old['name'],'period'=>sprintf('%04d-%02d',$year,$month),'previous_reading'=>$old['previous_reading'],'current_reading'=>$old['current_reading'],'usage_m3'=>$old['usage_m3'],'condition_status'=>$old['condition_status']],JSON_UNESCAPED_UNICODE)]);
    $this->recalculateFutureReadings($db,(int)$old['meter_id'],$year,$month,$lastCurrent);
    $db->commit();header('Location: ?page=readings&deleted=1');return;
   }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
  }
  if($action==='update-reading'){
   $db->beginTransaction();
   try{
    $q=$db->prepare('SELECT r.*,m.initial_reading,m.code,m.name FROM meter_readings r JOIN meters m ON m.id=r.meter_id WHERE r.id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch();
    if(!$old)throw new \RuntimeException('Pencatatan tidak ditemukan.');
    $month=(int)$old['reading_month'];$year=(int)$old['reading_year'];$billYear=$month===12?$year+1:$year;$semester=($month===12||$month<=5)?1:2;
    $q=$db->prepare("SELECT COUNT(*) FROM semester_collective_bills WHERE year=? AND semester=? AND status='finalized'");$q->execute([$billYear,$semester]);
    if($q->fetchColumn())throw new \RuntimeException('Pencatatan tidak dapat diedit karena tagihan semester sudah difinalisasi.');
    $q=$db->prepare("SELECT current_reading FROM meter_readings WHERE meter_id=? AND id<>? AND (reading_year<? OR (reading_year=? AND reading_month<?)) ORDER BY reading_year DESC,reading_month DESC LIMIT 1");$q->execute([$old['meter_id'],$id,$year,$year,$month]);$prior=$q->fetchColumn();
    $previous=$prior===false?(float)$old['initial_reading']:(float)$prior;
    $condition=(string)($_POST['condition']??'');
    if(!in_array($condition,['normal','rusak','tidak_ada'],true))throw new \RuntimeException('Kondisi meter tidak valid.');
    $note=trim((string)($_POST['note']??''));
    $recorded=trim((string)($_POST['recorded_at']??$old['recorded_at']));
    $dt=\DateTimeImmutable::createFromFormat('!Y-m-d',$recorded);
    if(!$dt||$dt->format('Y-m-d')!==$recorded)throw new \RuntimeException('Tanggal pencatatan tidak valid.');
    $current=$previous;$usage=0.0;$estimated=0;$refs=[];
    if($condition==='normal'){
     $raw=str_replace(',','.',trim((string)($_POST['current_reading']??'')));
     if($raw===''||!is_numeric($raw))throw new \RuntimeException('Angka meter sekarang wajib diisi.');
     $current=(float)$raw;$usage=$current-$previous;
     if($usage<0)throw new \RuntimeException('Angka meter sekarang tidak boleh lebih kecil daripada angka sebelumnya.');
    }elseif($condition==='rusak'||$condition==='tidak_ada'){
     $current=$previous;
     if($note==='')throw new \RuntimeException('Keterangan wajib diisi untuk kondisi rusak atau tidak ada pemakaian.');
    }
    $db->prepare('UPDATE meter_readings SET recorded_at=?,previous_reading=?,current_reading=?,usage_m3=?,condition_status=?,is_estimated=?,estimate_refs=?,note=? WHERE id=?')->execute([$recorded,$previous,$current,$usage,$condition,$estimated,json_encode($refs),$note,$id]);
    $after=['recorded_at'=>$recorded,'previous_reading'=>$previous,'current_reading'=>$current,'usage_m3'=>$usage,'condition'=>$condition,'is_estimated'=>$estimated,'note'=>$note];
    $db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'reading.correct','meter_readings',$id,json_encode(['before'=>$old,'after'=>$after],JSON_UNESCAPED_UNICODE)]);
    $this->recalculateFutureReadings($db,(int)$old['meter_id'],$year,$month,$current);
    $db->commit();header('Location: ?page=readings&saved=1');return;
   }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
  }
 }
 $rows=$db->query('SELECT r.*,m.code,m.name,u.full_name FROM meter_readings r JOIN meters m ON m.id=r.meter_id JOIN users u ON u.id=r.recorded_by ORDER BY r.reading_year DESC,r.reading_month DESC,m.code')->fetchAll();
 $readingData=[];
 foreach($rows as $r){$readingData[(int)$r['id']]=['id'=>(int)$r['id'],'code'=>$r['code'],'name'=>$r['name'],'period'=>$this->month((int)$r['reading_month']).' '.$r['reading_year'],'recorded_at'=>$r['recorded_at'],'condition_status'=>$r['condition_status'],'current_reading'=>$r['current_reading'],'previous_reading'=>$r['previous_reading'],'note'=>(string)$r['note'],'is_estimated'=>(int)$r['is_estimated']];}
 $isAdmin=(Security::user()['role']??'')==='administrator';
 $this->layout('Riwayat Pencatatan',function()use($rows,$readingData,$isAdmin){
  echo '<div class="page-heading"><div><h1>Riwayat Pencatatan</h1><p>Daftar pembacaan aktual dan estimasi meter. Koreksi dan penghapusan tercatat di activity log serta terkunci jika semester sudah difinalisasi.</p></div><div class="d-flex flex-wrap gap-2"><a href="?page=import" class="btn btn-outline-primary"><i class="bi bi-upload"></i> Import Pencatatan</a><a href="?page=readings" class="btn btn-primary"><i class="bi bi-pencil-square"></i> Catat meter</a></div></div>';
  if(isset($_GET['saved']))echo '<div class="alert alert-success">Koreksi pencatatan berhasil disimpan.</div>';
  if(isset($_GET['deleted']))echo '<div class="alert alert-success">Pencatatan berhasil dihapus.</div>';
  if(!$rows){
   echo '<div class="panel"><p class="mb-3">Belum ada pencatatan meter tersimpan.</p><a href="?page=readings" class="btn btn-primary">Buat pencatatan pertama</a></div>';return;
  }
  $tableRows=[];
  foreach($rows as $r){
   $cond=$r['is_estimated']?'Estimasi rusak':match($r['condition_status']){'normal'=>'Normal','rusak'=>'Rusak','tidak_ada'=>'Tidak ada pemakaian','penggantian'=>'Penggantian',default=>(string)$r['condition_status']};
   $actions='<a href="#" class="btn btn-sm btn-outline-primary me-1 btn-edit-reading" data-id="'.(int)$r['id'].'"><i class="bi bi-pencil"></i> Edit</a>';
   if($isAdmin)$actions.='<a href="#" class="btn btn-sm btn-outline-danger btn-delete-reading" data-id="'.(int)$r['id'].'"><i class="bi bi-trash"></i> Hapus</a>';
   $tableRows[]=[$this->month((int)$r['reading_month']).' '.$r['reading_year'],$r['code'],$r['name'],number_format((float)$r['previous_reading'],2),number_format((float)$r['current_reading'],2),number_format((float)$r['usage_m3'],2).' m³',$cond,$r['full_name'],$actions];
  }
  echo '<div class="panel">'.$this->table(['Periode','Kode','Meter','Angka sebelumnya','Angka sekarang','Pemakaian','Kondisi','Petugas','Aksi'],$tableRows).'</div>';
  echo '<template id="readingFormTpl"><form id="readingForm" class="text-start"><div class="reading-info mb-3"><div class="fw-semibold" id="readingInfoMeter"></div><div class="small text-muted" id="readingInfoPeriod"></div></div><div class="row g-3"><div class="col-md-6"><label class="form-label">Tanggal pencatatan</label><input class="form-control" type="date" name="recorded_at" required></div><div class="col-md-6"><label class="form-label">Kondisi</label><select class="form-select" name="condition" id="readingCondition"><option value="normal">Normal</option><option value="tidak_ada">Tidak ada pemakaian</option></select></div><div class="col-md-6" id="readingCurrentWrap"><label class="form-label">Angka meter sekarang</label><input class="form-control" type="number" step="0.01" min="0" name="current_reading"><div class="form-text">Angka sebelumnya: <span id="readingPrev"></span></div></div><div class="col-12"><label class="form-label">Keterangan / alasan</label><textarea class="form-control" name="note" rows="2"></textarea><div class="form-text" id="readingConditionHelp"></div></div></div></form></template>';
  echo '<script>window.readingData='.json_encode($readingData,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT).';</script>';
  echo <<<'JS'
<script>
(function () {
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const readings = window.readingData || {};
  const formHtml = document.getElementById('readingFormTpl').innerHTML;
  function submitPost(fields) {
    const form = document.createElement('form');
    form.method = 'post';
    form.action = '?page=readings';
    form.style.display = 'none';
    Object.keys(fields).forEach(function (key) {
      const input = document.createElement('input');
      input.type = 'hidden'; input.name = key; input.value = fields[key];
      form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
  }
  function updateReadingCondition(form) {
    const cond = form.elements.condition.value;
    const wrap = document.getElementById('readingCurrentWrap');
    const help = document.getElementById('readingConditionHelp');
    const input = form.elements.current_reading;
    if (cond === 'normal') {
      wrap.classList.remove('d-none');
      input.required = true;
      help.textContent = 'Pemakaian dihitung dari selisih angka sekarang dengan angka sebelumnya.';
    } else if (cond === 'rusak') {
      wrap.classList.add('d-none');
      input.required = false;
      help.textContent = 'Pemakaian dicatat 0 m³ tanpa estimasi; angka aktual tidak berubah. Tuliskan keterangan.';
    } else {
      wrap.classList.add('d-none');
      input.required = false;
      help.textContent = 'Pemakaian 0 m³. Tuliskan alasan pada keterangan.';
    }
  }
  function openReadingModal(reading) {
    Swal.fire({
      title: 'Edit Pencatatan',
      html: formHtml,
      width: 680,
      showCancelButton: true,
      confirmButtonText: 'Simpan Koreksi',
      cancelButtonText: 'Batal',
      confirmButtonColor: '#1455c0',
      focusConfirm: false,
      didOpen: function () {
        const form = document.getElementById('readingForm');
        form.elements.condition.add(new Option('Rusak', 'rusak'));
        document.getElementById('readingInfoMeter').textContent = reading.code + ' · ' + reading.name;
        document.getElementById('readingInfoPeriod').textContent = 'Periode ' + reading.period;
        document.getElementById('readingPrev').textContent = Number(reading.previous_reading).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        form.elements.recorded_at.value = reading.recorded_at || '';
        form.elements.condition.value = (reading.condition_status === 'rusak' || reading.condition_status === 'tidak_ada') ? reading.condition_status : 'normal';
        form.elements.current_reading.value = reading.current_reading !== null && reading.current_reading !== undefined ? reading.current_reading : '';
        form.elements.note.value = reading.note || '';
        form.elements.condition.addEventListener('change', function () { updateReadingCondition(form); });
        updateReadingCondition(form);
      },
      preConfirm: function () {
        const form = document.getElementById('readingForm');
        if (!form.reportValidity()) return false;
        const data = Object.fromEntries(new FormData(form).entries());
        if (data.condition === 'normal') {
          if (String(data.current_reading).trim() === '' || Number(data.current_reading) < 0) {
            Swal.showValidationMessage('Angka meter sekarang wajib diisi dan tidak boleh negatif.');
            return false;
          }
        }
        if ((data.condition === 'rusak' || data.condition === 'tidak_ada') && data.note.trim() === '') {
          Swal.showValidationMessage('Keterangan wajib diisi untuk kondisi rusak atau tidak ada pemakaian.');
          return false;
        }
        return data;
      }
    }).then(function (result) {
      if (!result.isConfirmed || !result.value) return;
      submitPost(Object.assign({}, result.value, {
        _csrf: csrf,
        action: 'update-reading',
        reading_id: reading.id
      }));
    });
  }
  document.querySelectorAll('.btn-edit-reading').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      const r = readings[btn.getAttribute('data-id')];
      if (r) openReadingModal(r);
    });
  });
  document.querySelectorAll('.btn-delete-reading').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      const r = readings[btn.getAttribute('data-id')];
      if (!r) return;
      Swal.fire({
        title: 'Hapus Pencatatan?',
        html: 'Pencatatan <strong>' + r.code + ' · ' + r.period + '</strong> akan dihapus permanen. Pencatatan berikutnya pada meter yang sama akan dihitung ulang.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#dc3545',
        reverseButtons: true
      }).then(function (result) {
        if (result.isConfirmed) submitPost({ _csrf: csrf, action: 'delete-reading', reading_id: r.id });
      });
    });
  });
})();
</script>
JS;
 });
}
private function monthlyCorrections():void {
 $db=DB::p();$year=(int)($_GET['year']??date('Y'));$sem=(int)($_GET['semester']??(date('n')<=6?1:2));if(!in_array($sem,[1,2],true))$sem=1;
 if($_SERVER['REQUEST_METHOD']==='POST'){
  Security::requireAdmin();$year=(int)($_POST['year']??$year);$sem=(int)($_POST['semester']??$sem);if(!in_array($sem,[1,2],true))throw new \RuntimeException('Semester tidak valid.');$lock=$db->prepare("SELECT COUNT(*) FROM semester_collective_bills WHERE year=? AND semester=? AND status='finalized'");$lock->execute([$year,$sem]);if($lock->fetchColumn())throw new \RuntimeException('Koreksi tidak dapat diubah setelah tagihan semester difinalisasi.');$periods=$this->periods($year,$sem);$ph=implode(',',array_fill(0,count($periods),'?'));$q=$db->prepare("SELECT DISTINCT r.reading_year,r.reading_month,m.size_inch FROM meter_readings r JOIN meters m ON m.id=r.meter_id WHERE m.code LIKE 'WM%' AND r.condition_status='rusak' AND CONCAT(r.reading_year,'-',LPAD(r.reading_month,2,'0')) IN ($ph)");$q->execute($periods);$allowed=[];foreach($q as $row)$allowed[(int)$row['reading_year'].'-'.(int)$row['reading_month'].'-'.$row['size_inch']]=true;$years=$_POST['reading_year']??[];$months=$_POST['reading_month']??[];$sizes=$_POST['size']??[];$usages=$_POST['usage']??[];$notes=$_POST['note']??[];$db->beginTransaction();
  try{$save=$db->prepare('INSERT INTO watermeter_month_corrections(year,month,size_inch,usage_m3,note,corrected_by) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE usage_m3=VALUES(usage_m3),note=VALUES(note),corrected_by=VALUES(corrected_by)');$delete=$db->prepare('DELETE FROM watermeter_month_corrections WHERE year=? AND month=? AND size_inch=?');foreach($sizes as $i=>$size){$ry=(int)($years[$i]??0);$rm=(int)($months[$i]??0);$key=$ry.'-'.$rm.'-'.$size;if(!isset($allowed[$key]))continue;$raw=trim((string)($usages[$i]??''));$note=trim((string)($notes[$i]??''));if($raw===''){$delete->execute([$ry,$rm,$size]);continue;}if(!is_numeric($raw)||(float)$raw<0)throw new \RuntimeException('Pemakaian koreksi harus berupa angka minimal 0.');if($note==='')throw new \RuntimeException('Keterangan wajib diisi untuk setiap angka koreksi.');$value=round((float)$raw,2);$save->execute([$ry,$rm,$size,$value,$note,(int)Security::user()['id']]);$db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'reading.monthly_billing_correction','watermeter_month_corrections',null,json_encode(['year'=>$ry,'month'=>$rm,'size_inch'=>$size,'usage_m3'=>$value,'note'=>$note],JSON_UNESCAPED_UNICODE)]);}$db->commit();header('Location: ?page=corrections&year='.$year.'&semester='.$sem.'&saved=1');return;}catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 $periods=$this->periods($year,$sem);$ph=implode(',',array_fill(0,count($periods),'?'));$q=$db->prepare("SELECT r.reading_year,r.reading_month,m.size_inch,COUNT(DISTINCT m.id) broken_meters,COUNT(r.id) broken_readings,c.usage_m3 corrected_usage,c.note correction_note FROM meter_readings r JOIN meters m ON m.id=r.meter_id LEFT JOIN watermeter_month_corrections c ON c.year=r.reading_year AND c.month=r.reading_month AND c.size_inch=m.size_inch WHERE m.code LIKE 'WM%' AND r.condition_status='rusak' AND CONCAT(r.reading_year,'-',LPAD(r.reading_month,2,'0')) IN ($ph) GROUP BY r.reading_year,r.reading_month,m.size_inch,c.usage_m3,c.note ORDER BY r.reading_year,r.reading_month,CAST(m.size_inch AS DECIMAL(8,3))");$q->execute($periods);$broken=$q->fetchAll();$groups=[];foreach($this->billRows($year,$sem) as $row){if(!str_starts_with((string)$row['code'],'WM'))continue;foreach($row['months'] as $period=>$usage){$key=$period.'|'.$row['size_inch'];if(!isset($groups[$key]))$groups[$key]=['period'=>$period,'size'=>$row['size_inch'],'usage'=>0.0,'meters'=>0];$groups[$key]['usage']+=(float)$usage;$groups[$key]['meters']++;}}uasort($groups,fn($a,$b)=>strcmp($a['period'],$b['period'])?:((float)$a['size']<=>(float)$b['size']));
 $this->layout('Koreksi Perhitungan',function()use($year,$sem,$groups,$broken){echo '<div class="page-heading"><div><h1>Koreksi Perhitungan Bulanan</h1><p>Koreksi berlaku per bulan dan ukuran Watermeter. Jika ada meter rusak, angka ini menggantikan total gabungan Watermeter seukuran pada bulan tersebut.</p></div><a class="btn btn-outline-primary" href="?page=bills&year='.$year.'&semester='.$sem.'">Tagihan Semester</a></div><div class="panel mb-3"><form class="row g-2"><input type="hidden" name="page" value="corrections"><div class="col-auto"><label>Tahun tagihan</label><input class="form-control" type="number" name="year" value="'.$year.'"></div><div class="col-auto"><label>Semester</label><select class="form-select" name="semester"><option value="1" '.($sem===1?'selected':'').'>1 · Des–Mei</option><option value="2" '.($sem===2?'selected':'').'>2 · Jun–Nov</option></select></div><div class="col-auto align-self-end"><button class="btn btn-outline-primary">Tampilkan</button></div></form></div>';if(isset($_GET['saved']))echo '<div class="alert alert-success">Koreksi bulanan disimpan dan digunakan pada tagihan semester.</div>';echo '<div class="panel mb-3"><h2>Rekap pemakaian Watermeter per bulan dan ukuran</h2>';if(!$groups)echo '<p class="mb-0">Belum ada Watermeter untuk periode ini.</p>';else{echo '<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Bulan</th><th>Ukuran</th><th>Jumlah meter</th><th>Total gabungan</th></tr></thead><tbody>';foreach($groups as $g)echo '<tr><td>'.Security::e($this->month((int)substr($g['period'],5)).' '.substr($g['period'],0,4)).'</td><td>'.Security::e($g['size']).'"</td><td>'.(int)$g['meters'].'</td><td>'.number_format($g['usage'],2).' m³</td></tr>';echo '</tbody></table></div>';}echo '</div><div class="panel"><h2>Koreksi angka gabungan meter rusak</h2><p class="muted">Masukkan total gabungan seluruh Watermeter dengan ukuran sama untuk bulan yang memuat catatan rusak. Angka ini menggantikan total bulan tersebut pada rincian dan tagihan semester. Kosongkan untuk menghapus koreksi tersimpan.</p>';if(!$broken)echo '<p class="mb-0">Tidak ada catatan kondisi rusak pada Watermeter di semester ini.</p>';else{echo '<form method="post">'.$this->token().'<input type="hidden" name="action" value="save-corrections"><input type="hidden" name="year" value="'.$year.'"><input type="hidden" name="semester" value="'.$sem.'"><div class="table-responsive"><table class="table table-striped align-middle"><thead><tr><th>Bulan</th><th>Ukuran Watermeter</th><th>Meter rusak</th><th>Catatan rusak</th><th>Angka gabungan koreksi (m³)</th><th>Keterangan</th></tr></thead><tbody>';foreach($broken as $i=>$r){$size=(string)$r['size_inch'];$readingYear=(int)$r['reading_year'];$readingMonth=(int)$r['reading_month'];$value=$r['corrected_usage']!==null?(string)$r['corrected_usage']:'';$note=(string)($r['correction_note']??'');echo '<tr><td>'.Security::e($this->month($readingMonth).' '.$readingYear).'<input type="hidden" name="reading_year['.$i.']" value="'.$readingYear.'"><input type="hidden" name="reading_month['.$i.']" value="'.$readingMonth.'"></td><td>'.Security::e($size).'"<input type="hidden" name="size['.$i.']" value="'.Security::e($size).'"></td><td>'.(int)$r['broken_meters'].'</td><td>'.(int)$r['broken_readings'].'</td><td><input class="form-control" type="number" min="0" step="0.01" name="usage['.$i.']" value="'.Security::e($value).'" placeholder="0.00"></td><td><input class="form-control" name="note['.$i.']" maxlength="500" value="'.Security::e($note).'" placeholder="Alasan koreksi"></td></tr>';}echo '</tbody></table></div><button class="btn btn-primary">Simpan koreksi</button> <a class="btn btn-outline-secondary" href="?page=bills&year='.$year.'&semester='.$sem.'">Lanjut ke Tagihan Semester</a></form>';}echo '</div>';});
}
private function corrections():void {
 $db=DB::p();$year=(int)($_GET['year']??date('Y'));$sem=(int)($_GET['semester']??(date('n')<=6?1:2));if(!in_array($sem,[1,2],true))$sem=1;
 if($_SERVER['REQUEST_METHOD']==='POST'){
  Security::requireAdmin();$year=(int)($_POST['year']??$year);$sem=(int)($_POST['semester']??$sem);if(!in_array($sem,[1,2],true))throw new \RuntimeException('Semester tidak valid.');$periods=$this->periods($year,$sem);$ph=implode(',',array_fill(0,count($periods),'?'));
  $lock=$db->prepare("SELECT COUNT(*) FROM semester_collective_bills WHERE year=? AND semester=? AND status='finalized'");$lock->execute([$year,$sem]);if($lock->fetchColumn())throw new \RuntimeException('Koreksi tidak dapat diubah setelah tagihan semester difinalisasi.');
  $q=$db->prepare("SELECT DISTINCT m.size_inch FROM meter_readings r JOIN meters m ON m.id=r.meter_id WHERE m.code LIKE 'WM%' AND r.condition_status='rusak' AND CONCAT(r.reading_year,'-',LPAD(r.reading_month,2,'0')) IN ($ph)");$q->execute($periods);$allowed=$q->fetchAll(\PDO::FETCH_COLUMN);$usages=$_POST['usage']??[];$notes=$_POST['note']??[];$sizes=$_POST['size']??[];$db->beginTransaction();
  try{$save=$db->prepare('INSERT INTO watermeter_size_corrections(year,semester,size_inch,usage_m3,note,corrected_by) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE usage_m3=VALUES(usage_m3),note=VALUES(note),corrected_by=VALUES(corrected_by)');$delete=$db->prepare('DELETE FROM watermeter_size_corrections WHERE year=? AND semester=? AND size_inch=?');foreach($allowed as $size){$index=array_search($size,$sizes,true);if($index===false)continue;$raw=trim((string)($usages[$index]??''));$note=trim((string)($notes[$index]??''));if($raw===''){$delete->execute([$year,$sem,$size]);continue;}if(!is_numeric($raw)||(float)$raw<0)throw new \RuntimeException('Pemakaian koreksi harus berupa angka minimal 0.');if($note==='')throw new \RuntimeException('Keterangan wajib diisi untuk setiap angka koreksi.');$value=round((float)$raw,2);$save->execute([$year,$sem,$size,$value,$note,(int)Security::user()['id']]);$db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'reading.billing_correction','watermeter_size_corrections',null,json_encode(['year'=>$year,'semester'=>$sem,'size_inch'=>$size,'usage_m3'=>$value,'note'=>$note],JSON_UNESCAPED_UNICODE)]);}$db->commit();header('Location: ?page=corrections&year='.$year.'&semester='.$sem.'&saved=1');return;}catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 $periods=$this->periods($year,$sem);$ph=implode(',',array_fill(0,count($periods),'?'));$q=$db->prepare("SELECT m.size_inch,COUNT(DISTINCT m.id) broken_meters,COUNT(r.id) broken_readings,c.usage_m3 corrected_usage,c.note correction_note FROM meter_readings r JOIN meters m ON m.id=r.meter_id LEFT JOIN watermeter_size_corrections c ON c.year=? AND c.semester=? AND c.size_inch=m.size_inch WHERE m.code LIKE 'WM%' AND r.condition_status='rusak' AND CONCAT(r.reading_year,'-',LPAD(r.reading_month,2,'0')) IN ($ph) GROUP BY m.size_inch,c.usage_m3,c.note ORDER BY CAST(m.size_inch AS DECIMAL(8,3))");$q->execute(array_merge([$year,$sem],$periods));$broken=$q->fetchAll();$groups=[];
 foreach($this->billRows($year,$sem) as $row){if(!str_starts_with((string)$row['code'],'WM'))continue;$size=(string)$row['size_inch'];if(!isset($groups[$size]))$groups[$size]=['meters'=>0,'usage'=>0.0,'bill'=>0.0];$groups[$size]['meters']++;$groups[$size]['usage']+=(float)$row['usage'];$groups[$size]['bill']+=(float)$row['bill'];}uksort($groups,fn($a,$b)=>(float)$a<=>(float)$b);
 $this->layout('Koreksi Perhitungan',function()use($year,$sem,$groups,$broken){echo '<div class="page-heading"><div><h1>Koreksi Perhitungan</h1><p>Rekap pemakaian Watermeter menurut ukuran. Bila ada meter rusak, angka koreksi menggantikan total gabungan seluruh Watermeter ukuran itu untuk semester terpilih.</p></div><a class="btn btn-outline-primary" href="?page=bills&year='.$year.'&semester='.$sem.'">Tagihan Semester</a></div><div class="panel mb-3"><form class="row g-2"><input type="hidden" name="page" value="corrections"><div class="col-auto"><label>Tahun</label><input class="form-control" type="number" name="year" value="'.$year.'"></div><div class="col-auto"><label>Semester</label><select class="form-select" name="semester"><option value="1" '.($sem===1?'selected':'').'>1 · Des–Mei</option><option value="2" '.($sem===2?'selected':'').'>2 · Jun–Nov</option></select></div><div class="col-auto align-self-end"><button class="btn btn-outline-primary">Tampilkan</button></div></form></div>';if(isset($_GET['saved']))echo '<div class="alert alert-success">Koreksi perhitungan disimpan dan digunakan pada tagihan semester.</div>';echo '<div class="panel mb-3"><h2>Rekap Watermeter menurut ukuran</h2>';if(!$groups)echo '<p class="mb-0">Belum ada Watermeter untuk periode ini.</p>';else{echo '<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Ukuran</th><th>Jumlah meter</th><th>Total pemakaian</th><th>Perkiraan tagihan</th></tr></thead><tbody>';foreach($groups as $size=>$g)echo '<tr><td>'.Security::e($size).'"</td><td>'.(int)$g['meters'].'</td><td>'.number_format($g['usage'],2).' m³</td><td>Rp '.number_format($g['bill'],0,',','.').'</td></tr>';echo '</tbody></table></div>';}echo '</div><div class="panel"><h2>Koreksi meter rusak per ukuran</h2><p class="muted">Angka koreksi adalah total gabungan pemakaian seluruh Watermeter dengan ukuran yang sama. Nilai ini menggantikan total kelompok ukuran tersebut pada rincian dan tagihan semester. Kosongkan untuk menghapus koreksi tersimpan.</p>';if(!$broken)echo '<p class="mb-0">Tidak ada catatan kondisi rusak pada Watermeter di semester ini.</p>';else{echo '<form method="post">'.$this->token().'<input type="hidden" name="action" value="save-corrections"><input type="hidden" name="year" value="'.$year.'"><input type="hidden" name="semester" value="'.$sem.'"><div class="table-responsive"><table class="table table-striped align-middle"><thead><tr><th>Ukuran Watermeter</th><th>Meter rusak</th><th>Catatan rusak</th><th>Angka gabungan koreksi (m³)</th><th>Keterangan</th></tr></thead><tbody>';foreach($broken as $i=>$r){$size=(string)$r['size_inch'];$value=$r['corrected_usage']!==null?(string)$r['corrected_usage']:'';$note=(string)($r['correction_note']??'');echo '<tr><td>'.Security::e($size).'"<input type="hidden" name="size['.$i.']" value="'.Security::e($size).'"></td><td>'.(int)$r['broken_meters'].'</td><td>'.(int)$r['broken_readings'].'</td><td><input class="form-control" type="number" min="0" step="0.01" name="usage['.$i.']" value="'.Security::e($value).'" placeholder="0.00"></td><td><input class="form-control" name="note['.$i.']" maxlength="500" value="'.Security::e($note).'" placeholder="Alasan koreksi"></td></tr>';}echo '</tbody></table></div><button class="btn btn-primary">Simpan koreksi</button> <a class="btn btn-outline-secondary" href="?page=bills&year='.$year.'&semester='.$sem.'">Lanjut ke Tagihan Semester</a></form>';}echo '</div>';});
}
private function recalculateFutureReadings(\PDO $db,int $meterId,int $year,int $month,float $lastCurrent):void {$q=$db->prepare("SELECT * FROM meter_readings WHERE meter_id=? AND (reading_year>? OR (reading_year=? AND reading_month>?)) ORDER BY reading_year,reading_month FOR UPDATE");$q->execute([$meterId,$year,$year,$month]);$future=$q->fetchAll();foreach($future as $row){$ry=(int)$row['reading_year'];$rm=(int)$row['reading_month'];$billYear=$rm===12?$ry+1:$ry;$semester=($rm===12||$rm<=5)?1:2;$lock=$db->prepare("SELECT COUNT(*) FROM semester_collective_bills WHERE year=? AND semester=? AND status='finalized'");$lock->execute([$billYear,$semester]);if($lock->fetchColumn())throw new \RuntimeException('Ada pencatatan lanjutan pada semester yang sudah difinalisasi; koreksi dibatalkan agar tagihan tetap terkunci.');$condition=$row['condition_status'];$previous=$lastCurrent;$current=(float)$row['current_reading'];$usage=(float)$row['usage_m3'];$estimated=(int)$row['is_estimated'];$refs=json_decode((string)$row['estimate_refs'],true)?:[];if($condition==='normal'){$usage=$current-$previous;if($usage<0)throw new \RuntimeException('Koreksi membuat angka periode berikutnya lebih kecil daripada angka sebelumnya; koreksi dibatalkan.');$estimated=0;$refs=[];$current=(float)$row['current_reading'];}elseif($condition==='rusak'||$condition==='tidak_ada'){$usage=0.0;$estimated=0;$refs=[];$current=$previous;}else{$lastCurrent=(float)$row['current_reading'];continue;}$db->prepare('UPDATE meter_readings SET previous_reading=?,current_reading=?,usage_m3=?,is_estimated=?,estimate_refs=? WHERE id=?')->execute([$previous,$current,$usage,$estimated,json_encode($refs),(int)$row['id']]);$db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'reading.cascade_correction','meter_readings',(int)$row['id'],json_encode(['previous_reading'=>$previous,'current_reading'=>$current,'usage_m3'=>$usage,'is_estimated'=>$estimated],JSON_UNESCAPED_UNICODE)]);$lastCurrent=$current;}}private function bills():void {
 $year=(int)($_GET['year']??date('Y'));$sem=(int)($_GET['semester']??(date('n')<=6?1:2));if(!in_array($sem,[1,2],true))$sem=1;
 $months=$this->periods($year,$sem);$rows=$this->billRows($year,$sem);$db=DB::p();
 if($_SERVER['REQUEST_METHOD']==='POST'){Security::requireAdmin();if(($_POST['action']??'finalize')==='unfinalize')$this->unfinalize($year,$sem);else $this->finalize($year,$sem);header('Location: ?page=bills&year='.$year.'&semester='.$sem);return;}
 $q=$db->prepare('SELECT * FROM semester_collective_bills WHERE year=? AND semester=?');$q->execute([$year,$sem]);$collective=$q->fetch()?:null;
 $finalized=$collective&&$collective['status']==='finalized'?1:0;
 $hasPayments=$finalized?($this->paidAmount($db,$year,$sem)>0):false;
 $this->layout('Tagihan Semester',function()use($year,$sem,$months,$rows,$finalized,$hasPayments,$collective){
  $totalUsage=0.0;$totalBill=0.0;
  foreach($rows as $r){if(str_starts_with((string)$r['code'],'WM')||str_starts_with((string)$r['code'],'FM')){$totalUsage+=(float)$r['usage'];$totalBill+=(float)$r['bill'];}}
  $displayRows=[];$watermeterGroups=[];foreach($rows as $r){if(str_starts_with((string)$r['code'],'WM')){$size=(string)$r['size_inch'];if(!isset($watermeterGroups[$size]))$watermeterGroups[$size]=['code'=>'WM '.$size.'"','name'=>'Gabungan Watermeter ukuran '.$size.'"','size_inch'=>$size,'months'=>array_fill_keys($months,0.0),'usage'=>0.0,'meters'=>0];$watermeterGroups[$size]['usage']+=(float)$r['usage'];$watermeterGroups[$size]['meters']++;foreach($months as $period)$watermeterGroups[$size]['months'][$period]+=(float)($r['months'][$period]??0);}else{$displayRows[]=['code'=>$r['code'],'name'=>$r['name'],'size_inch'=>$r['size_inch'],'months'=>$r['months'],'usage'=>$r['usage'],'meters'=>1];}}foreach($watermeterGroups as $group)$displayRows[]=$group;usort($displayRows,fn($a,$b)=>strcmp((string)$a['code'],(string)$b['code']));
  echo '<div class="page-heading"><div><h1>Tagihan Semester '.$sem.' · '.$year.'</h1><p>Semua tagihan Watermeter (WM) dan Flowmeter (FM) pada semester ini digabung menjadi satu tagihan. Tiap semester terpisah dan tidak digabung dengan semester lain. Semester 1: Desember–Mei. Semester 2: Juni–November.</p></div></div><div class="panel"><form class="row g-2 mb-3"><input type="hidden" name="page" value="bills"><div class="col-auto"><label>Tahun</label><input class="form-control" type="number" name="year" value="'.$year.'"></div><div class="col-auto"><label>Semester</label><select class="form-select" name="semester"><option value="1" '.($sem===1?'selected':'').'>1 · Des–Mei</option><option value="2" '.($sem===2?'selected':'').'>2 · Jun–Nov</option></select></div><div class="col-auto align-self-end"><button class="btn btn-outline-primary">Tampilkan</button></div></form>';
  if($finalized){echo '<div class="alert alert-success d-flex align-items-center justify-content-between"><strong>Tagihan gabungan sudah difinalisasi</strong>';if(!$hasPayments&&(Security::user()['role']??'')==='administrator')echo '<form method="post" onsubmit="return confirm(\'Batalkan finalisasi semester ini? Tagihan akan kembali dapat dikoreksi.\')">'.$this->token().'<input type="hidden" name="action" value="unfinalize"><button class="btn btn-outline-danger btn-sm">Unfinalisasi</button></form>';elseif($hasPayments)echo '<span class="small">Unfinalisasi terkunci karena pembayaran sudah tercatat.</span>';echo '</div>';}else echo '<div class="alert alert-warning">Belum difinalisasi</div>';
  echo '<div class="row g-3 mb-3"><div class="col-md-4"><div class="stat-card"><div><div class="muted small">Total pemakaian semua meter</div><strong>'.number_format($totalUsage,2).' m³</strong></div></div></div><div class="col-md-4"><div class="stat-card"><div><div class="muted small">Tagihan gabungan semester</div><strong>Rp '.number_format($finalized?(float)$collective['bill_amount']:$totalBill,0,',','.').'</strong></div></div></div><div class="col-md-4"><div class="stat-card"><div><div class="muted small">Status</div><strong>'.($finalized?'Final':'Draft').'</strong></div></div></div></div>';
  echo '<h2>Rincian pemakaian per meter</h2><p class="muted small">Watermeter digabung menurut ukuran; angka koreksi meter rusak sudah masuk ke total kelompoknya. Flowmeter tetap ditampilkan per meter.</p><div class="table-responsive"><table class="table table-striped table-sm"><thead><tr><th>Kode / kelompok</th><th>Meter</th><th>Ukuran</th>';foreach($months as $period)echo '<th>'.$this->month((int)substr($period,5)).'</th>';echo '<th>Total m³</th></tr></thead><tbody>';
  foreach($displayRows as $r){echo '<tr><td>'.Security::e($r['code']).'</td><td>'.Security::e($r['name']).($r['meters']>1?' ('.$r['meters'].' meter)':'').'</td><td>'.Security::e($r['size_inch']).'"</td>';foreach($months as $period)echo '<td>'.number_format((float)($r['months'][$period]??0),2).'</td>';echo '<td>'.number_format($r['usage'],2).'</td></tr>';}
  echo '</tbody><tfoot><tr><th colspan="'.(3+count($months)).'">TOTAL</th><th>'.number_format($totalUsage,2).' m³</th></tr></tfoot></table></div>';
  if((Security::user()['role']??'')==='administrator'&&!$finalized)echo '<a class="btn btn-outline-primary" href="?page=corrections&year='.$year.'&semester='.$sem.'">Koreksi Perhitungan</a> <form class="d-inline" method="post" onsubmit="return confirm(\'Finalisasi dan kunci tagihan gabungan semester ini?\')">'.$this->token().'<input type="hidden" name="action" value="finalize"><button class="btn btn-primary">Finalisasi tagihan gabungan</button></form> ';
  echo '<a class="btn btn-outline-secondary mt-2" href="?page=reports&type=semester&year='.$year.'&semester='.$sem.'">Preview / PDF</a> <a class="btn btn-outline-primary mt-2" href="?page=payments&year='.$year.'&semester='.$sem.'">Ke Pembayaran</a></div>';
 });
}
private function payments():void {
 $db=DB::p();$year=(int)($_GET['year']??date('Y'));$sem=(int)($_GET['semester']??(date('n')<=6?1:2));if(!in_array($sem,[1,2],true))$sem=1;
 if($_SERVER['REQUEST_METHOD']==='POST'){
  Security::requireAdmin();
  if(($_POST['action']??'')==='cancel-payment'){
   $batchId=(int)($_POST['batch_id']??0);$reason=trim($_POST['cancel_reason']??'');
   if($batchId<1||$reason==='')throw new \RuntimeException('Pilih pembayaran dan isi alasan pembatalan.');
   $db->beginTransaction();
   try{
    $q=$db->prepare('SELECT * FROM payment_batches WHERE id=? FOR UPDATE');$q->execute([$batchId]);$batch=$q->fetch();
    if(!$batch)throw new \RuntimeException('Pembayaran tidak ditemukan.');
    if($batch['cancelled_at']!==null)throw new \RuntimeException('Pembayaran ini sudah dibatalkan.');
    $db->prepare('UPDATE payment_batches SET cancelled_at=NOW(),cancelled_by=?,cancel_reason=? WHERE id=?')->execute([(int)Security::user()['id'],$reason,$batchId]);
    $db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'payment.cancel','payment_batches',$batchId,json_encode(['receipt_no'=>$batch['receipt_no'],'amount'=>$batch['amount'],'reason'=>$reason],JSON_UNESCAPED_UNICODE)]);
    $db->commit();header('Location: ?page=payments&year='.(int)$batch['year'].'&semester='.(int)$batch['semester'].'&cancelled=1');return;
   }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
  }
  $year=(int)($_POST['year']??0);$sem=(int)($_POST['semester']??0);$amount=round((float)($_POST['amount']??0),2);
  $paidAt=trim((string)($_POST['paid_at']??''));$dt=$paidAt===''?false:\DateTimeImmutable::createFromFormat('!Y-m-d',$paidAt);
  if($year<2000||$year>2200||!in_array($sem,[1,2],true)||$amount<=0)throw new \RuntimeException('Tahun, semester, dan jumlah pembayaran harus valid.');
  if(!$dt||$dt->format('Y-m-d')!==$paidAt)throw new \RuntimeException('Tanggal pembayaran tidak valid.');
  $receipt=trim($_POST['receipt_no']??'');if($receipt==='')throw new \RuntimeException('Nomor bukti pembayaran wajib diisi.');
  $db->beginTransaction();
  try{
   $q=$db->prepare("SELECT * FROM semester_collective_bills WHERE year=? AND semester=? AND status='finalized' FOR UPDATE");$q->execute([$year,$sem]);$bill=$q->fetch();
   if(!$bill)throw new \RuntimeException('Belum ada tagihan gabungan final untuk semester ini. Finalisasi tagihan terlebih dahulu.');
   $paid=$this->paidAmount($db,$year,$sem);$remaining=max(0,(float)$bill['bill_amount']-$paid);
   if($remaining<=0)throw new \RuntimeException('Tagihan gabungan semester ini sudah lunas.');
   if($amount>$remaining+0.0001)throw new \RuntimeException('Jumlah pembayaran melebihi sisa tagihan gabungan semester ini (Rp '.number_format($remaining,0,',','.').').');
   $q=$db->prepare('SELECT COUNT(*) FROM payment_batches WHERE receipt_no=?');$q->execute([$receipt]);$exists=(int)$q->fetchColumn();
   $q=$db->prepare('SELECT COUNT(*) FROM payments WHERE receipt_no=?');$q->execute([$receipt]);$exists+=(int)$q->fetchColumn();
   if($exists)throw new \RuntimeException('Nomor bukti pembayaran sudah digunakan.');
   $db->prepare('INSERT INTO payment_batches(year,semester,amount,paid_at,receipt_no,note,recorded_by) VALUES(?,?,?,?,?,?,?)')->execute([$year,$sem,$amount,$paidAt,$receipt,trim($_POST['note']??''),(int)Security::user()['id']]);
   $batch=(int)$db->lastInsertId();
   $invoiceNo=sprintf('INV-%d-S%d-%04d',$year,$sem,$batch);
   $db->prepare('UPDATE payment_batches SET invoice_no=? WHERE id=?')->execute([$invoiceNo,$batch]);
   $db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'payment.create','payment_batches',$batch,json_encode(['receipt_no'=>$receipt,'invoice_no'=>$invoiceNo,'amount'=>$amount,'year'=>$year,'semester'=>$sem],JSON_UNESCAPED_UNICODE)]);
   $db->commit();header('Location: ?page=payments&year='.$year.'&semester='.$sem.'&saved=1&batch='.$batch);return;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 $q=$db->prepare('SELECT * FROM semester_collective_bills WHERE year=? AND semester=?');$q->execute([$year,$sem]);$collective=$q->fetch()?:null;
 $finalized=$collective&&$collective['status']==='finalized';
 $rows=$this->billRows($year,$sem);
 $batches=$db->prepare('SELECT id,paid_at,receipt_no,invoice_no,amount,note,cancelled_at,cancel_reason FROM payment_batches WHERE year=? AND semester=? ORDER BY paid_at DESC,id DESC');$batches->execute([$year,$sem]);$receipts=$batches->fetchAll();
 $cancelTarget=null;
 if(isset($_GET['cancel_batch'])){$q=$db->prepare('SELECT * FROM payment_batches WHERE id=? AND year=? AND semester=?');$q->execute([(int)$_GET['cancel_batch'],$year,$sem]);$cancelTarget=$q->fetch()?:null;}
 $this->layout('Pembayaran Tagihan Gabungan',function()use($year,$sem,$collective,$finalized,$rows,$receipts,$cancelTarget,$db){
  $paid=$this->paidAmount($db,$year,$sem);
  $usage=0.0;$previewBill=0.0;$wmCount=0;
  foreach($rows as $r){if(str_starts_with((string)$r['code'],'WM')||str_starts_with((string)$r['code'],'FM')){$usage+=(float)$r['usage'];$previewBill+=(float)$r['bill'];$wmCount++;}}
  $due=$finalized?(float)$collective['bill_amount']:$previewBill;
  $remaining=max(0,$due-$paid);
  echo '<div class="page-heading"><div><h1>Pembayaran Tagihan Gabungan · Semester '.$sem.' '.$year.'</h1><p>Satu tagihan dan satu pembayaran untuk seluruh Watermeter (WM) dan Flowmeter (FM) pada semester ini. Pembayaran tiap semester terpisah dan tidak digabung dengan semester lain.</p></div></div>';
  if(isset($_GET['saved']))echo '<div class="alert alert-success">Pembayaran tagihan gabungan berhasil disimpan.'.((int)($_GET['batch']??0)>0?' <a class="btn btn-sm btn-primary ms-2" href="?page=invoice&id='.(int)$_GET['batch'].'">Lihat Invoice</a>':'').'</div>';
  if(isset($_GET['cancelled']))echo '<div class="alert alert-success">Pembayaran berhasil dibatalkan dan saldo tagihan dibuka kembali.</div>';
  echo '<div class="panel mb-3"><form class="row g-2" method="get"><input type="hidden" name="page" value="payments"><div class="col-auto"><label>Tahun</label><input class="form-control" type="number" name="year" value="'.$year.'"></div><div class="col-auto"><label>Semester</label><select class="form-select" name="semester"><option value="1" '.($sem===1?'selected':'').'>Semester 1 · Des–Mei</option><option value="2" '.($sem===2?'selected':'').'>Semester 2 · Jun–Nov</option></select></div><div class="col-auto align-self-end"><button class="btn btn-outline-primary">Tampilkan</button></div></form>';
  echo '<div class="row g-3 mt-2"><div class="col-md-3"><div class="stat-card"><div><div class="muted small">Total pemakaian ('.$wmCount.' meter)</div><strong>'.number_format($usage,2).' m³</strong></div></div></div><div class="col-md-3"><div class="stat-card"><div><div class="muted small">Tagihan gabungan</div><strong>Rp '.number_format($due,0,',','.').'</strong></div></div></div><div class="col-md-3"><div class="stat-card"><div><div class="muted small">Sudah dibayar</div><strong>Rp '.number_format($paid,0,',','.').'</strong></div></div></div><div class="col-md-3"><div class="stat-card"><div><div class="muted small">Sisa tagihan</div><strong>Rp '.number_format($remaining,0,',','.').'</strong></div></div></div></div></div>';
  if(!$finalized){echo '<div class="alert alert-warning">Tagihan gabungan semester ini belum difinalisasi. <a href="?page=bills&year='.$year.'&semester='.$sem.'">Buka Tagihan Semester</a> untuk memfinalisasi sebelum mencatat pembayaran.</div>';}
  elseif($remaining<=0){echo '<div class="alert alert-success">Tagihan gabungan semester ini sudah lunas.</div>';}
  elseif((Security::user()['role']??'')==='administrator'){echo '<div class="panel mb-3"><h2>Catat pembayaran tagihan gabungan</h2><form method="post" class="row g-3">'.$this->token().'<input type="hidden" name="action" value="pay"><input type="hidden" name="year" value="'.$year.'"><input type="hidden" name="semester" value="'.$sem.'"><div class="col-md-3"><label>Jumlah dibayar (maks Rp '.number_format($remaining,0,',','.').')</label><input class="form-control" type="number" min="0.01" max="'.number_format($remaining,2,'.','').'" step="0.01" name="amount" required></div><div class="col-md-3"><label>Tanggal pembayaran</label><input class="form-control" type="date" name="paid_at" value="'.date('Y-m-d').'" required></div><div class="col-md-3"><label>Nomor bukti</label><input class="form-control" name="receipt_no" required></div><div class="col-md-9"><label>Keterangan</label><input class="form-control" name="note"></div><div class="col-md-3 align-self-end"><button class="btn btn-primary">Simpan pembayaran</button></div></form><p class="muted small mt-2 mb-0">Pembayaran dicatat satu kali untuk total tagihan gabungan seluruh Watermeter dan Flowmeter semester ini.</p></div>';}
  echo '<div class="panel mb-3"><h2>Rincian pemakaian per meter · Semester '.$sem.' '.$year.'</h2>';
  if(!$rows)echo '<p>Belum ada data meter.</p>';
  else{
   $tableRows=[];
   foreach($rows as $r){if(!(str_starts_with((string)$r['code'],'WM')||str_starts_with((string)$r['code'],'FM')))continue;$tableRows[]=[$r['code'],$r['name'],$r['size_inch'].'"',number_format((float)$r['usage'],2).' m³'];}
   $tableRows[]=['','','TOTAL',number_format($usage,2).' m³'];
   echo $this->table(['Kode meter','Nama meter','Ukuran','Pemakaian semester'],$tableRows);
  }
  echo '</div><div class="panel"><h2>Bukti pembayaran tagihan gabungan</h2>';
  if(!$receipts)echo '<p>Belum ada pembayaran pada semester ini.</p>';
  else echo $this->table(['Invoice','Tanggal','Nomor bukti','Jumlah','Status','Aksi'],array_map(function($r)use($year,$sem){$actions='<a class="btn btn-sm btn-outline-primary" href="?page=invoice&id='.$r['id'].'">Invoice</a>';if((Security::user()['role']??'')==='administrator'&&$r['cancelled_at']===null)$actions.=' <a class="btn btn-sm btn-outline-danger" href="?page=payments&year='.$year.'&semester='.$sem.'&cancel_batch='.$r['id'].'">Batalkan</a>';return [$r['invoice_no']?:'—',$r['paid_at'],$r['receipt_no'],'Rp '.number_format($r['amount'],0,',','.'),$r['cancelled_at']?'Dibatalkan: '.$r['cancel_reason']:'Aktif',$actions];},$receipts));
  echo '</div>';
  if($cancelTarget&&$cancelTarget['cancelled_at']===null&&(Security::user()['role']??'')==='administrator')echo '<div class="panel mt-3"><h2>Batalkan pembayaran tagihan gabungan</h2><p>'.Security::e($cancelTarget['receipt_no'].' · Rp '.number_format((float)$cancelTarget['amount'],0,',','.')).'</p><form method="post" onsubmit="return confirm(\'Batalkan pembayaran ini? Saldo tagihan akan dibuka kembali.\')">'.$this->token().'<input type="hidden" name="action" value="cancel-payment"><input type="hidden" name="batch_id" value="'.(int)$cancelTarget['id'].'"><label>Alasan pembatalan</label><textarea class="form-control mb-3" name="cancel_reason" maxlength="255" required></textarea><button class="btn btn-danger">Konfirmasi pembatalan</button> <a class="btn btn-outline-secondary" href="?page=payments&year='.$year.'&semester='.$sem.'">Kembali</a></form></div>';
 });
}
private function invoice():void {
 $db=DB::p();$id=(int)($_GET['id']??0);
 $q=$db->prepare('SELECT pb.*,u.full_name recorder FROM payment_batches pb JOIN users u ON u.id=pb.recorded_by WHERE pb.id=?');$q->execute([$id]);$batch=$q->fetch();
 if(!$batch)throw new \RuntimeException('Pembayaran tidak ditemukan.');
 $year=(int)$batch['year'];$sem=(int)$batch['semester'];
 $q=$db->prepare('SELECT * FROM semester_collective_bills WHERE year=? AND semester=?');$q->execute([$year,$sem]);$bill=$q->fetch()?:null;
 $due=$bill?(float)$bill['bill_amount']:0.0;
 $paid=$this->paidAmount($db,$year,$sem);
 $remaining=max(0,$due-$paid);
 $cancelled=$batch['cancelled_at']!==null;
 $status=$cancelled?'DIBATALKAN':($remaining<=0?'LUNAS':'SEBAGIAN');
 $invoiceNo=(string)($batch['invoice_no']?:sprintf('INV-%d-S%d-%04d',$year,$sem,(int)$batch['id']));
 $rows=$this->billRows($year,$sem);
 $usageHtml='';$totalUsage=0.0;
 foreach($rows as $r){if(!(str_starts_with((string)$r['code'],'WM')||str_starts_with((string)$r['code'],'FM')))continue;$totalUsage+=(float)$r['usage'];$usageHtml.='<tr><td>'.Security::e($r['code']).'</td><td>'.Security::e($r['name']).'</td><td>'.Security::e($r['size_inch']).'"</td><td style="text-align:right">'.number_format((float)$r['usage'],2).'</td></tr>';}
 if($usageHtml==='')$usageHtml='<tr><td colspan="4">Tidak ada data pemakaian.</td></tr>';
 $usageHtml.='<tr><th colspan="3" style="text-align:right">TOTAL PEMAKAIAN</th><th style="text-align:right">'.number_format($totalUsage,2).' m³</th></tr>';
 $doc='<div class="invoice-doc"><div style="display:flex;justify-content:space-between;gap:20px"><div><h1 style="margin:0">INVOICE PEMBAYARAN</h1><p style="margin:4px 0 0">PENCATAT METER AIR</p></div><div style="text-align:right"><strong>'.Security::e($invoiceNo).'</strong><br>'.($cancelled?'<span style="color:#b91c1c;font-weight:700">DIBATALKAN</span>':'Status: '.Security::e($status)).'</div></div>';
 $doc.='<table border="1" cellspacing="0" cellpadding="6" style="width:100%;border-collapse:collapse;margin-top:16px"><tr><th align="left">No. Invoice</th><td>'.Security::e($invoiceNo).'</td><th align="left">Tanggal Pembayaran</th><td>'.Security::e($batch['paid_at']).'</td></tr><tr><th align="left">No. Bukti</th><td>'.Security::e($batch['receipt_no']).'</td><th align="left">Periode</th><td>Semester '.$sem.' '.$year.'</td></tr><tr><th align="left">Status</th><td>'.Security::e($status).'</td><th align="left">Dicatat Oleh</th><td>'.Security::e($batch['recorder']).'</td></tr></table>';
 if(trim((string)$batch['note'])!=='')$doc.='<p style="margin:10px 0 0"><strong>Keterangan:</strong> '.Security::e($batch['note']).'</p>';
 if($cancelled)$doc.='<p style="margin:10px 0 0;color:#b91c1c"><strong>Pembayaran dibatalkan:</strong> '.Security::e((string)$batch['cancel_reason']).'</p>';
 $doc.='<h2 style="margin:18px 0 8px;font-size:15px">Rincian Pemakaian Seluruh Watermeter &amp; Flowmeter</h2><table border="1" cellspacing="0" cellpadding="6" style="width:100%;border-collapse:collapse"><tr><th align="left">Kode</th><th align="left">Nama Meter</th><th align="left">Ukuran</th><th align="right">Pemakaian (m³)</th></tr>'.$usageHtml.'</table>';
 $doc.='<h2 style="margin:18px 0 8px;font-size:15px">Ringkasan Tagihan Gabungan</h2><table border="1" cellspacing="0" cellpadding="6" style="width:100%;border-collapse:collapse"><tr><th align="left">Total tagihan gabungan semester</th><td align="right">Rp '.number_format($due,0,',','.').'</td></tr><tr><th align="left">Jumlah dibayar (invoice ini)</th><td align="right">Rp '.number_format((float)$batch['amount'],0,',','.').'</td></tr><tr><th align="left">Total sudah dibayar semester</th><td align="right">Rp '.number_format($paid,0,',','.').'</td></tr><tr><th align="left">Sisa tagihan</th><td align="right">Rp '.number_format($remaining,0,',','.').'</td></tr></table>';
 $doc.='<p style="margin-top:24px">Petugas: '.Security::e(Security::user()['full_name']).'</p><p>Tanda tangan: __________________</p></div>';
 if(isset($_GET['pdf'])){
  $autoload=__DIR__.'/../../vendor/autoload.php';
  if(!is_file($autoload))throw new \RuntimeException('Jalankan composer install untuk mengaktifkan Dompdf');
  require_once $autoload;
  $pdf=new \Dompdf\Dompdf();
  $pdf->loadHtml('<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#111}h1{font-size:18px}table{page-break-inside:auto}th{background:#f1f5f9}</style></head><body>'.$doc.'</body></html>');
  $pdf->setPaper('A4','portrait');$pdf->render();$pdf->stream(preg_replace('/[^A-Za-z0-9._-]/','-',$invoiceNo).'.pdf');return;
 }
 $this->layout('Invoice '.$invoiceNo,function()use($doc,$invoiceNo){echo '<div class="page-heading"><div><h1>Invoice Pembayaran</h1><p>'.Security::e($invoiceNo).'</p></div><a class="btn btn-outline-secondary" href="?page=payments">Kembali ke Pembayaran</a></div><div class="panel report">'.$doc.'<div class="mt-3"><button class="btn btn-primary" onclick="window.print()">Print</button> <a class="btn btn-outline-primary" href="?page=invoice&id='.(int)($_GET['id']??0).'&pdf=1">Download PDF</a></div></div>';});
}
private function tariffs():void {
 $db=DB::p();
 if($_SERVER['REQUEST_METHOD']==='POST'){
  Security::requireAdmin();
  $action=(string)($_POST['action']??'create');
  $id=(int)($_POST['id']??0);
  if($action==='delete'){
   if($id<1)throw new \RuntimeException('Tarif tidak ditemukan.');
   $q=$db->prepare('SELECT * FROM tariff_settings WHERE id=?');$q->execute([$id]);$old=$q->fetch();
   if(!$old)throw new \RuntimeException('Tarif tidak ditemukan.');
   $db->prepare('DELETE FROM tariff_settings WHERE id=?')->execute([$id]);
   $db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'tariff.delete','tariff_settings',$id,json_encode($old,JSON_UNESCAPED_UNICODE)]);
   header('Location: ?page=tariffs&deleted=1');return;
  }
  $effective=trim((string)($_POST['effective_from']??''));
  $dt=$effective===''?false:\DateTimeImmutable::createFromFormat('!Y-m-d',$effective);
  if(!$dt||$dt->format('Y-m-d')!==$effective)throw new \RuntimeException('Tanggal berlaku tidak valid.');
  $rate=(float)($_POST['rate']??0);$factor=(float)($_POST['factor_percent']??0);$contribution=(float)($_POST['contribution_percent']??0);
  if($rate<=0||$factor<=0||$factor>100||$contribution<=0||$contribution>100)throw new \RuntimeException('Tarif TDA harus lebih dari 0; faktor dan kontribusi harus antara 0 dan 100.');
  $note=trim((string)($_POST['note']??''));
  $basis=trim((string)($_POST['regulation_basis']??''));
  $q=$db->prepare('SELECT COUNT(*) FROM tariff_settings WHERE effective_from=? AND id<>?');$q->execute([$effective,$id]);
  if((int)$q->fetchColumn()>0)throw new \RuntimeException('Tarif dengan tanggal berlaku tersebut sudah ada.');
  if($action==='update'){
   if($id<1)throw new \RuntimeException('Tarif tidak ditemukan.');
   $q=$db->prepare('SELECT * FROM tariff_settings WHERE id=?');$q->execute([$id]);$old=$q->fetch();
   if(!$old)throw new \RuntimeException('Tarif tidak ditemukan.');
   $db->prepare('UPDATE tariff_settings SET effective_from=?,rate=?,factor_percent=?,contribution_percent=?,note=?,regulation_basis=? WHERE id=?')->execute([$effective,$rate,$factor,$contribution,$note,$basis,$id]);
   $after=['effective_from'=>$effective,'rate'=>$rate,'factor_percent'=>$factor,'contribution_percent'=>$contribution,'note'=>$note,'regulation_basis'=>$basis];
   $db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'tariff.update','tariff_settings',$id,json_encode(['before'=>$old,'after'=>$after],JSON_UNESCAPED_UNICODE)]);
   header('Location: ?page=tariffs&saved=1');return;
  }
  $db->prepare('INSERT INTO tariff_settings(effective_from,rate,factor_percent,contribution_percent,note,regulation_basis,created_by) VALUES(?,?,?,?,?,?,?)')->execute([$effective,$rate,$factor,$contribution,$note,$basis,(int)Security::user()['id']]);
  $newId=(int)$db->lastInsertId();
  $db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'tariff.create','tariff_settings',$newId,json_encode(['effective_from'=>$effective,'rate'=>$rate,'factor_percent'=>$factor,'contribution_percent'=>$contribution,'note'=>$note,'regulation_basis'=>$basis],JSON_UNESCAPED_UNICODE)]);
  header('Location: ?page=tariffs&saved=1');return;
 }
 $rows=$db->query('SELECT * FROM tariff_settings ORDER BY effective_from DESC')->fetchAll();
 $tariffData=[];
 foreach($rows as $r)$tariffData[(int)$r['id']]=['id'=>(int)$r['id'],'effective_from'=>$r['effective_from'],'rate'=>$r['rate'],'factor_percent'=>$r['factor_percent'],'contribution_percent'=>$r['contribution_percent'],'note'=>(string)$r['note'],'regulation_basis'=>(string)($r['regulation_basis']??'')];
 $isAdmin=(Security::user()['role']??'')==='administrator';
 $this->layout('Tarif',function()use($rows,$tariffData,$isAdmin){
  echo '<div class="page-heading"><div><h1>Pengaturan Tarif</h1><p>Tarif TDA, faktor, kontribusi, dan dasar peraturan yang berlaku per tanggal.</p></div>'.($isAdmin?'<button type="button" class="btn btn-primary" id="openTariffModal"><i class="bi bi-plus-lg"></i> Tambah Tarif</button>':'').'</div>';
  if(isset($_GET['saved']))echo '<div class="alert alert-success">Tarif berhasil disimpan.</div>';
  if(isset($_GET['deleted']))echo '<div class="alert alert-success">Tarif berhasil dihapus.</div>';
  $tableRows=[];
  foreach($rows as $r){
   $actions=$isAdmin?'<a href="#" class="btn btn-sm btn-outline-primary me-1 btn-edit-tariff" data-id="'.(int)$r['id'].'"><i class="bi bi-pencil"></i> Edit</a><a href="#" class="btn btn-sm btn-outline-danger btn-delete-tariff" data-id="'.(int)$r['id'].'"><i class="bi bi-trash"></i> Hapus</a>':'—';
   $tableRows[]=[$r['effective_from'],'Rp '.number_format((float)$r['rate'],0,',','.'),$r['factor_percent'].'%',$r['contribution_percent'].'%',$r['regulation_basis']?:'—',$r['note'],$actions];
  }
  echo '<div class="panel">'.$this->table(['Berlaku','Tarif TDA','Faktor','Kontribusi','Dasar Peraturan','Keterangan','Aksi'],$tableRows).'</div>';
  echo '<template id="tariffFormTpl"><form id="tariffForm" class="text-start"><div class="mb-3"><label class="form-label">Tanggal berlaku</label><input class="form-control" type="date" name="effective_from" required></div><div class="row g-3"><div class="col-md-4"><label class="form-label">Tarif TDA (Rp)</label><input class="form-control" type="number" step="0.01" min="1" name="rate" value="3900" required></div><div class="col-md-4"><label class="form-label">Faktor (%)</label><input class="form-control" type="number" step="0.01" min="0.01" max="100" name="factor_percent" value="80" required></div><div class="col-md-4"><label class="form-label">Kontribusi (%)</label><input class="form-control" type="number" step="0.01" min="0.01" max="100" name="contribution_percent" value="15" required></div></div><div class="mt-3"><label class="form-label">Dasar Peraturan</label><input class="form-control" name="regulation_basis" maxlength="500" placeholder="Contoh: Peraturan Bupati No. ... Tahun ..."></div><div class="mt-3"><label class="form-label">Keterangan</label><input class="form-control" name="note" maxlength="255"></div></form></template>';
  echo '<script>window.tariffData='.json_encode($tariffData,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT).';</script>';
  echo <<<'JS'
<script>
(function () {
  const openBtn = document.getElementById('openTariffModal');
  if (!openBtn) return;
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const tariffs = window.tariffData || {};
  const formHtml = document.getElementById('tariffFormTpl').innerHTML;
  const now = new Date();
  const today = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
  function submitPost(fields) {
    const form = document.createElement('form');
    form.method = 'post';
    form.action = '?page=tariffs';
    form.style.display = 'none';
    Object.keys(fields).forEach(function (key) {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = key;
      input.value = fields[key];
      form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
  }
  function openModal(tariff) {
    const editing = !!tariff;
    Swal.fire({
      title: editing ? 'Edit Tarif' : 'Tambah Tarif',
      html: formHtml,
      width: 560,
      showCancelButton: true,
      confirmButtonText: editing ? 'Simpan Perubahan' : 'Simpan Tarif',
      cancelButtonText: 'Batal',
      confirmButtonColor: '#1455c0',
      focusConfirm: false,
      didOpen: function () {
        const form = document.getElementById('tariffForm');
        form.elements.effective_from.value = editing ? tariff.effective_from : today;
        if (editing) {
          form.elements.rate.value = tariff.rate;
          form.elements.factor_percent.value = tariff.factor_percent;
          form.elements.contribution_percent.value = tariff.contribution_percent;
          form.elements.regulation_basis.value = tariff.regulation_basis || '';
          form.elements.note.value = tariff.note || '';
        }
      },
      preConfirm: function () {
        const form = document.getElementById('tariffForm');
        if (!form.reportValidity()) return false;
        const data = Object.fromEntries(new FormData(form).entries());
        if (Number(data.rate) <= 0 || Number(data.factor_percent) <= 0 || Number(data.factor_percent) > 100 || Number(data.contribution_percent) <= 0 || Number(data.contribution_percent) > 100) {
          Swal.showValidationMessage('Tarif TDA harus lebih dari 0; faktor dan kontribusi antara 0 dan 100.');
          return false;
        }
        return data;
      }
    }).then(function (result) {
      if (!result.isConfirmed || !result.value) return;
      submitPost(Object.assign({}, result.value, {
        _csrf: csrf,
        action: editing ? 'update' : 'create',
        id: editing ? tariff.id : 0
      }));
    });
  }
  document.getElementById('openTariffModal').addEventListener('click', function () { openModal(null); });
  document.querySelectorAll('.btn-edit-tariff').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      const t = tariffs[btn.getAttribute('data-id')];
      if (t) openModal(t);
    });
  });
  document.querySelectorAll('.btn-delete-tariff').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      const t = tariffs[btn.getAttribute('data-id')];
      if (!t) return;
      Swal.fire({
        title: 'Hapus Tarif?',
        html: 'Tarif berlaku <strong>' + t.effective_from + '</strong> (Rp ' + Number(t.rate).toLocaleString('id-ID') + ') akan dihapus permanen.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#dc3545',
        reverseButtons: true
      }).then(function (result) {
        if (result.isConfirmed) submitPost({ _csrf: csrf, action: 'delete', id: t.id });
      });
    });
  });
})();
</script>
JS;
 });
}
private function users():void {
 $db=DB::p();
 $actorId=(int)Security::user()['id'];
 if($_SERVER['REQUEST_METHOD']==='POST'){
  Security::requireAdmin();
  $action=(string)($_POST['action']??'create');
  $id=(int)($_POST['id']??0);
  if($action==='delete'){
   if($id<1)throw new \RuntimeException('Pengguna tidak ditemukan.');
   $q=$db->prepare('SELECT * FROM users WHERE id=?');$q->execute([$id]);$old=$q->fetch();
   if(!$old)throw new \RuntimeException('Pengguna tidak ditemukan.');
   if($id===$actorId)throw new \RuntimeException('Anda tidak dapat menghapus akun sendiri.');
   if($old['role']==='administrator'&&(int)$old['active']===1){
    $q=$db->prepare("SELECT COUNT(*) FROM users WHERE role='administrator' AND active=1 AND id<>?");$q->execute([$id]);
    if((int)$q->fetchColumn()===0)throw new \RuntimeException('Minimal harus ada satu administrator aktif.');
   }
   try{$db->prepare('DELETE FROM users WHERE id=?')->execute([$id]);}
   catch(\PDOException $e){
    if($e->getCode()==='23000')throw new \RuntimeException('Pengguna tidak dapat dihapus karena memiliki riwayat pencatatan atau transaksi. Nonaktifkan akun melalui tombol Edit.');
    throw $e;
   }
   $db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([$actorId,'user.delete','users',$id,json_encode(['username'=>$old['username'],'full_name'=>$old['full_name'],'role'=>$old['role']],JSON_UNESCAPED_UNICODE)]);
   header('Location: ?page=users&deleted=1');return;
  }
  $fullName=trim((string)($_POST['full_name']??''));$username=trim((string)($_POST['username']??''));$password=(string)($_POST['password']??'');$role=(string)($_POST['role']??'');$active=((string)($_POST['active']??'1'))==='1'?1:0;
  if($fullName===''||$username==='')throw new \RuntimeException('Nama lengkap dan username wajib diisi.');
  if(!in_array($role,['administrator','petugas'],true))throw new \RuntimeException('Role tidak valid.');
  if($action==='update'){
   if($id<1)throw new \RuntimeException('Pengguna tidak ditemukan.');
   $q=$db->prepare('SELECT * FROM users WHERE id=?');$q->execute([$id]);$old=$q->fetch();
   if(!$old)throw new \RuntimeException('Pengguna tidak ditemukan.');
   if($id===$actorId&&($role!=='administrator'||$active!==1))throw new \RuntimeException('Anda tidak dapat menonaktifkan atau mengubah role akun sendiri.');
   if($old['role']==='administrator'&&(int)$old['active']===1&&($role!=='administrator'||$active!==1)){
    $q=$db->prepare("SELECT COUNT(*) FROM users WHERE role='administrator' AND active=1 AND id<>?");$q->execute([$id]);
    if((int)$q->fetchColumn()===0)throw new \RuntimeException('Minimal harus ada satu administrator aktif.');
   }
   if($password!==''&&strlen($password)<12)throw new \RuntimeException('Password minimal 12 karakter.');
   $q=$db->prepare('SELECT COUNT(*) FROM users WHERE username=? AND id<>?');$q->execute([$username,$id]);
   if((int)$q->fetchColumn()>0)throw new \RuntimeException('Username sudah digunakan.');
   if($password!==''){
    $db->prepare('UPDATE users SET username=?,password_hash=?,full_name=?,role=?,active=? WHERE id=?')->execute([$username,password_hash($password,PASSWORD_DEFAULT),$fullName,$role,$active,$id]);
   }else{
    $db->prepare('UPDATE users SET username=?,full_name=?,role=?,active=? WHERE id=?')->execute([$username,$fullName,$role,$active,$id]);
   }
   $after=['username'=>$username,'full_name'=>$fullName,'role'=>$role,'active'=>$active];
   $before=['username'=>$old['username'],'full_name'=>$old['full_name'],'role'=>$old['role'],'active'=>(int)$old['active']];
   $db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([$actorId,'user.update','users',$id,json_encode(['before'=>$before,'after'=>$after,'password_changed'=>$password!==''],JSON_UNESCAPED_UNICODE)]);
   header('Location: ?page=users&updated=1');return;
  }
  if(strlen($password)<12)throw new \RuntimeException('Password minimal 12 karakter.');
  $q=$db->prepare('SELECT COUNT(*) FROM users WHERE username=?');$q->execute([$username]);
  if((int)$q->fetchColumn()>0)throw new \RuntimeException('Username sudah digunakan.');
  $db->prepare('INSERT INTO users(username,password_hash,full_name,role,active) VALUES(?,?,?,?,?)')->execute([$username,password_hash($password,PASSWORD_DEFAULT),$fullName,$role,$active]);
  $newId=(int)$db->lastInsertId();
  $db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([$actorId,'user.create','users',$newId,json_encode(['username'=>$username,'full_name'=>$fullName,'role'=>$role,'active'=>$active],JSON_UNESCAPED_UNICODE)]);
  header('Location: ?page=users&saved=1');return;
 }
 $rows=$db->query('SELECT id,username,full_name,role,active,created_at FROM users ORDER BY full_name')->fetchAll();
 $userData=[];
 foreach($rows as $u)$userData[(int)$u['id']]=['id'=>(int)$u['id'],'username'=>$u['username'],'full_name'=>$u['full_name'],'role'=>$u['role'],'active'=>(int)$u['active']];
 $this->layout('Pengguna',function()use($rows,$userData,$actorId){
  echo '<div class="page-heading"><div><h1>Manajemen Pengguna</h1><p>Kelola akun administrator dan petugas.</p></div><button type="button" class="btn btn-primary" id="openUserModal"><i class="bi bi-person-plus"></i> Tambah Pengguna</button></div>';
  if(isset($_GET['saved']))echo '<div class="alert alert-success">Pengguna berhasil ditambahkan.</div>';
  if(isset($_GET['updated']))echo '<div class="alert alert-success">Data pengguna berhasil diperbarui.</div>';
  if(isset($_GET['deleted']))echo '<div class="alert alert-success">Pengguna berhasil dihapus.</div>';
  $tableRows=[];
  foreach($rows as $u){
   $actions='<a href="#" class="btn btn-sm btn-outline-primary me-1 btn-edit-user" data-id="'.(int)$u['id'].'"><i class="bi bi-pencil"></i> Edit</a>';
   if((int)$u['id']!==$actorId)$actions.='<a href="#" class="btn btn-sm btn-outline-danger btn-delete-user" data-id="'.(int)$u['id'].'"><i class="bi bi-trash"></i> Hapus</a>';
   $tableRows[]=[$u['full_name'],$u['username'],$u['role'],$u['active']?'Aktif':'Nonaktif',$actions];
  }
  echo '<div class="panel">'.$this->table(['Nama','Username','Role','Status','Aksi'],$tableRows).'</div>';
  echo '<template id="userFormTpl"><form id="userForm" class="text-start"><div class="mb-3"><label class="form-label">Nama lengkap</label><input class="form-control" name="full_name" maxlength="120" required></div><div class="mb-3"><label class="form-label">Username</label><input class="form-control" name="username" maxlength="60" autocomplete="off" required></div><div class="mb-3"><label class="form-label" id="userPasswordLabel">Password (minimal 12 karakter)</label><input class="form-control" type="password" name="password" minlength="12" autocomplete="new-password" required></div><div class="row g-3"><div class="col-md-6"><label class="form-label">Role</label><select class="form-select" name="role" required><option value="petugas">Petugas</option><option value="administrator">Administrator</option></select></div><div class="col-md-6"><label class="form-label">Status</label><select class="form-select" name="active" required><option value="1">Aktif</option><option value="0">Nonaktif</option></select></div></div></form></template>';
  echo '<script>window.userData='.json_encode($userData,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT).';</script>';
  echo <<<'JS'
<script>
(function () {
  const openBtn = document.getElementById('openUserModal');
  if (!openBtn) return;
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const users = window.userData || {};
  const formHtml = document.getElementById('userFormTpl').innerHTML;
  function submitPost(fields) {
    const form = document.createElement('form');
    form.method = 'post';
    form.action = '?page=users';
    form.style.display = 'none';
    Object.keys(fields).forEach(function (key) {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = key;
      input.value = fields[key];
      form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
  }
  function openUserModal(user) {
    const editing = !!user;
    Swal.fire({
      title: editing ? 'Edit Pengguna' : 'Tambah Pengguna',
      html: formHtml,
      width: 520,
      showCancelButton: true,
      confirmButtonText: editing ? 'Simpan Perubahan' : 'Simpan Pengguna',
      cancelButtonText: 'Batal',
      confirmButtonColor: '#1455c0',
      focusConfirm: false,
      didOpen: function () {
        const form = document.getElementById('userForm');
        const pwd = form.elements.password;
        const label = document.getElementById('userPasswordLabel');
        if (editing) {
          form.elements.full_name.value = user.full_name || '';
          form.elements.username.value = user.username || '';
          form.elements.role.value = user.role || 'petugas';
          form.elements.active.value = String(user.active === 1 ? '1' : '0');
          pwd.required = false;
          if (label) label.textContent = 'Password baru (kosongkan jika tidak diubah, minimal 12 karakter)';
        } else {
          pwd.required = true;
          if (label) label.textContent = 'Password (minimal 12 karakter)';
        }
      },
      preConfirm: function () {
        const form = document.getElementById('userForm');
        if (!form.reportValidity()) return false;
        const data = Object.fromEntries(new FormData(form).entries());
        if (data.full_name.trim() === '' || data.username.trim() === '') {
          Swal.showValidationMessage('Nama lengkap dan username wajib diisi.');
          return false;
        }
        if (!editing && data.password.length < 12) {
          Swal.showValidationMessage('Password minimal 12 karakter.');
          return false;
        }
        if (editing && data.password.length > 0 && data.password.length < 12) {
          Swal.showValidationMessage('Password baru minimal 12 karakter.');
          return false;
        }
        return data;
      }
    }).then(function (result) {
      if (!result.isConfirmed || !result.value) return;
      submitPost(Object.assign({}, result.value, {
        _csrf: csrf,
        action: editing ? 'update' : 'create',
        id: editing ? user.id : 0
      }));
    });
  }
  openBtn.addEventListener('click', function () { openUserModal(null); });
  document.querySelectorAll('.btn-edit-user').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      const u = users[btn.getAttribute('data-id')];
      if (u) openUserModal(u);
    });
  });
  document.querySelectorAll('.btn-delete-user').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      const u = users[btn.getAttribute('data-id')];
      if (!u) return;
      Swal.fire({
        title: 'Hapus Pengguna?',
        html: 'Akun <strong>' + u.username + '</strong> (' + u.full_name + ') akan dihapus permanen. Jika akun memiliki riwayat pencatatan/transaksi, nonaktifkan melalui Edit.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#dc3545',
        reverseButtons: true
      }).then(function (result) {
        if (result.isConfirmed) submitPost({ _csrf: csrf, action: 'delete', id: u.id });
      });
    });
  });
})();
</script>
JS;
 });
}
private function menuItems():array {return ['dashboard'=>['Dashboard','bi-grid'],'meters'=>['Master Meter Air','bi-speedometer2'],'readings'=>['Pencatatan Bulanan','bi-pencil-square'],'import'=>['Import Pencatatan','bi-upload'],'bills'=>['Tagihan Semester','bi-receipt'],'payments'=>['Pembayaran','bi-cash-coin'],'reports'=>['Laporan','bi-file-earmark-bar-graph']];}
private function canAccess(string $page):bool {$user=Security::user();if(!$user)return false;if(($user['role']??'')==='administrator')return true;$page=match($page){'sync'=>'readings','invoice'=>'payments','history'=>'readings',default=>$page};if(in_array($page,['users','access','tariffs','corrections'],true))return false;$items=$this->menuItems();if(!isset($items[$page]))$page='dashboard';$q=DB::p()->prepare('SELECT allowed FROM user_menu_permissions WHERE user_id=? AND menu_key=?');$q->execute([(int)$user['id'],$page]);$allowed=$q->fetchColumn();return $allowed===false||((int)$allowed===1);}
private function menuAccess():void {
 Security::requireAdmin();$db=DB::p();$items=$this->menuItems();
 if($_SERVER['REQUEST_METHOD']==='POST'){
  $userId=(int)($_POST['user_id']??0);$q=$db->prepare("SELECT id,username,full_name,role FROM users WHERE id=? AND role='petugas'");$q->execute([$userId]);$target=$q->fetch();if(!$target)throw new \RuntimeException('Akun petugas tidak ditemukan.');
  $selected=array_fill_keys(array_filter((array)($_POST['menus']??[]),'is_string'),true);$db->beginTransaction();
  try{$delete=$db->prepare('DELETE FROM user_menu_permissions WHERE user_id=?');$delete->execute([$userId]);$save=$db->prepare('INSERT INTO user_menu_permissions(user_id,menu_key,allowed) VALUES(?,?,?)');foreach($items as $key=>$item)$save->execute([$userId,$key,isset($selected[$key])?1:0]);$db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')->execute([(int)Security::user()['id'],'user.menu_permissions.update','users',$userId,json_encode(['username'=>$target['username'],'menus'=>array_keys(array_intersect_key($selected,$items))],JSON_UNESCAPED_UNICODE)]);$db->commit();header('Location: ?page=access&id='.$userId.'&saved=1');return;}catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 $users=$db->query("SELECT id,username,full_name FROM users WHERE role='petugas' ORDER BY full_name")->fetchAll();$userId=(int)($_GET['id']??($users[0]['id']??0));$target=null;foreach($users as $u)if((int)$u['id']===$userId){$target=$u;break;}if(!$target&&$users){$target=$users[0];$userId=(int)$target['id'];}
 $permissions=[];if($target){$q=$db->prepare('SELECT menu_key,allowed FROM user_menu_permissions WHERE user_id=?');$q->execute([$userId]);foreach($q as $row)$permissions[$row['menu_key']]=(int)$row['allowed'];}
 $this->layout('Hak Akses Menu',function()use($items,$users,$target,$userId,$permissions){echo '<div class="page-heading"><div><h1>Hak Akses Menu</h1><p>Pilih menu yang dapat dibuka oleh setiap akun petugas. Administrator selalu memiliki akses penuh.</p></div></div>';if(isset($_GET['saved']))echo '<div class="alert alert-success">Hak akses menu berhasil disimpan.</div>';if(!$users){echo '<div class="panel">Belum ada akun petugas. Tambahkan akun melalui <a href="?page=users">Manajemen Pengguna</a>.</div>';return;}echo '<div class="panel mb-3"><form method="get" class="row g-2 align-items-end"><input type="hidden" name="page" value="access"><div class="col-md-6"><label class="form-label">Akun petugas</label><select class="form-select" name="id">';foreach($users as $u)echo '<option value="'.(int)$u['id'].'" '.((int)$u['id']===$userId?'selected':'').'>'.Security::e($u['full_name'].' ('.$u['username'].')').'</option>';echo '</select></div><div class="col-auto"><button class="btn btn-outline-primary">Pilih pengguna</button></div></form></div><div class="panel"><h2>'.Security::e($target['full_name']).'</h2><form method="post">'.$this->token().'<input type="hidden" name="user_id" value="'.$userId.'"><div class="row g-3">';foreach($items as $key=>$item){$checked=$permissions[$key]??1;echo '<div class="col-md-6 col-xl-4"><label class="form-check border rounded p-3 d-flex gap-2 align-items-center"><input class="form-check-input ms-0" type="checkbox" name="menus[]" value="'.Security::e($key).'" '.($checked?'checked':'').'><span><i class="bi '.Security::e($item[1]).' me-2"></i>'.Security::e($item[0]).'</span></label></div>';}echo '</div><div class="mt-4"><button class="btn btn-primary">Simpan hak akses</button></div></form></div>';});
}
private function reports():void {
 $year=(int)($_GET['year']??date('Y'));$sem=(int)($_GET['semester']??(date('n')<=6?1:2));
 if($year<2000||$year>2200)$year=(int)date('Y');
 if(!in_array($sem,[1,2],true))$sem=1;
 $db=DB::p();$months=$this->periods($year,$sem);$rows=$this->billRows($year,$sem);
 $q=$db->prepare('SELECT * FROM semester_collective_bills WHERE year=? AND semester=?');$q->execute([$year,$sem]);$collective=$q->fetch()?:null;
 $finalized=$collective&&$collective['status']==='finalized';
 $paid=$this->paidAmount($db,$year,$sem);
 $totalUsage=0.0;$totalBill=0.0;$meterRows=[];$watermeterReportGroups=[];$monthTotals=array_fill_keys($months,0.0);$correctedMonthTotals=[];$hasCorrections=false;
 foreach($rows as $r){
  if(!(str_starts_with((string)$r['code'],'WM')||str_starts_with((string)$r['code'],'FM')))continue;
  $totalUsage+=(float)$r['usage'];$totalBill+=(float)$r['bill'];if(str_starts_with((string)$r['code'],'WM')){$size=(string)$r['size_inch'];if(!isset($watermeterReportGroups[$size]))$watermeterReportGroups[$size]=['id'=>'wm-size-'.$size,'code'=>'WM '.$size.'"','name'=>'Gabungan Watermeter ukuran '.$size.'"','size_inch'=>$size,'months'=>array_fill_keys($months,0.0),'corrected_periods'=>[],'has_correction'=>false,'usage'=>0.0];$watermeterReportGroups[$size]['usage']+=(float)$r['usage'];foreach($months as $p){$watermeterReportGroups[$size]['months'][$p]+=(float)($r['months'][$p]??0);if(!empty($r['corrected_periods'][$p])){$watermeterReportGroups[$size]['corrected_periods'][$p]=true;$watermeterReportGroups[$size]['has_correction']=true;}}}else{$meterRows[]=$r;}
  foreach($months as $p){$monthTotals[$p]+=(float)($r['months'][$p]??0);if(!empty($r['corrected_periods'][$p])){$correctedMonthTotals[$p]=true;$hasCorrections=true;}}
 }
 foreach($watermeterReportGroups as $group)$meterRows[]=$group;usort($meterRows,fn($a,$b)=>strcmp((string)$a['code'],(string)$b['code']));
 $due=$finalized?(float)$collective['bill_amount']:$totalBill;
 $remaining=max(0,$due-$paid);
 $paidPercent=$due>0?min(100,(int)round($paid/$due*100)):($paid>0?100:0);
 $statusLabel=$finalized?'Final':'Draft (belum difinalisasi)';
 $printed=date('d-m-Y H:i');
 $monthNames=[];foreach($months as $p)$monthNames[]=$this->month((int)substr($p,5));
 $firstPeriod=$months[0];$lastPeriod=$months[count($months)-1];
 $periodLabel=$this->month((int)substr($firstPeriod,5)).' '.substr($firstPeriod,0,4).' – '.$this->month((int)substr($lastPeriod,5)).' '.substr($lastPeriod,0,4);
 $years=[(int)date('Y'),$year];
 $yrRows=$db->query('SELECT DISTINCT reading_year y FROM meter_readings UNION SELECT DISTINCT year FROM semester_collective_bills UNION SELECT DISTINCT year FROM payment_batches')->fetchAll();
 foreach($yrRows as $yr)$years[]=(int)$yr['y'];
 $minYear=max(2000,min($years)-1);$maxYear=min(2200,max($years)+1);
 $yearOptions=range($minYear,$maxYear);rsort($yearOptions);
 $isEmpty=!$meterRows||$totalUsage<=0.0;
 if(isset($_GET['csv'])){
  $file='rekap-tagihan-semester-'.$sem.'-'.$year.'.csv';
  header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="'.$file.'"');
  $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
  fputcsv($out,['REKAP TAGIHAN GABUNGAN SEMESTER '.$sem.' TAHUN '.$year]);
  fputcsv($out,['Periode',$periodLabel,'Status',$statusLabel]);
  fputcsv($out,array_merge(['No','Kode','Meter','Ukuran (inci)'],$monthNames,['Total m³']));
  $no=0;
  foreach($meterRows as $r){
   $no++;$line=[$no,$r['code'],$r['name'],$r['size_inch']];
   foreach($months as $p)$line[]=number_format((float)($r['months'][$p]??0),2,'.','').(!empty($r['corrected_periods'][$p])?'*':'');
   $line[]=number_format((float)$r['usage'],2,'.','').(!empty($r['has_correction'])?'*':'');
   fputcsv($out,$line);
  }
  $totalLine=['','','','TOTAL PEMAKAIAN'];
  foreach($months as $p)$totalLine[]=number_format((float)$monthTotals[$p],2,'.','').(!empty($correctedMonthTotals[$p])?'*':'');
  $totalLine[]=number_format($totalUsage,2,'.','').($hasCorrections?'*':'');
  fputcsv($out,$totalLine);
  if($hasCorrections)fputcsv($out,['* Angka memakai koreksi gabungan Watermeter berdasarkan ukuran yang sama.']);
  fputcsv($out,[]);
  fputcsv($out,['Total tagihan gabungan semester',number_format($due,2,'.','')]);
  fputcsv($out,['Sudah dibayar',number_format($paid,2,'.','')]);
  fputcsv($out,['Sisa tagihan',number_format($remaining,2,'.','')]);
  fclose($out);return;
 }
 $doc='<div class="report-head"><div class="report-title-row"><div><h1>REKAP TAGIHAN GABUNGAN</h1><p class="report-subtitle">Semester '.$sem.' '.$year.' · '.Security::e($periodLabel).'</p></div><div class="report-status '.($finalized?'is-final':'is-draft').'">'.Security::e($statusLabel).'</div></div><div class="report-meta"><span><strong>PENCATAT METER AIR</strong></span><span>Watermeter (WM) &amp; Flowmeter (FM)</span><span>Dicetak: '.Security::e($printed).'</span></div></div>';
 $doc.='<table class="report-table"><thead><tr><th>No</th><th>Kode</th><th>Meter</th><th>Ukuran</th>';
 foreach($monthNames as $mn)$doc.='<th class="num">'.Security::e($mn).'</th>';
 $doc.='<th class="num">Total m³</th></tr></thead><tbody>';
 $no=0;
 foreach($meterRows as $r){
  $no++;$doc.='<tr><td>'.$no.'</td><td>'.Security::e($r['code']).'</td><td>'.Security::e($r['name']).'</td><td>'.Security::e($r['size_inch']).'"</td>';
  foreach($months as $p)$doc.='<td class="num">'.number_format((float)($r['months'][$p]??0),2,',','.').(!empty($r['corrected_periods'][$p])?'*':'').'</td>';
  $doc.='<td class="num">'.number_format((float)$r['usage'],2,',','.').(!empty($r['has_correction'])?'*':'').'</td></tr>';
 }
 if(!$meterRows)$doc.='<tr class="report-empty-row"><td colspan="'.(5+count($months)).'">Belum ada data meter.</td></tr>';
 $doc.='</tbody><tfoot><tr><th colspan="4">TOTAL PEMAKAIAN (m³)</th>';
 foreach($months as $p)$doc.='<th class="num">'.number_format((float)$monthTotals[$p],2,',','.').(!empty($correctedMonthTotals[$p])?'*':'').'</th>';
 $doc.='<th class="num">'.number_format($totalUsage,2,',','.').($hasCorrections?'*':'').'</th></tr></tfoot></table>';
 if($hasCorrections)$doc.='<p class="muted small">* Angka memakai koreksi gabungan Watermeter berdasarkan ukuran yang sama.</p>';
 $doc.='<table class="report-summary"><tr><th>Total tagihan gabungan semester</th><td class="num">Rp '.number_format($due,0,',','.').'</td></tr><tr><th>Sudah dibayar ('.$paidPercent.'%)</th><td class="num">Rp '.number_format($paid,0,',','.').'</td></tr><tr><th>Sisa tagihan</th><td class="num">Rp '.number_format($remaining,0,',','.').'</td></tr></table>';
 $doc.='<div class="report-sign"><p>Petugas: '.Security::e(Security::user()['full_name']).'</p><p>Tanda tangan: __________________</p></div>';
 if(isset($_GET['pdf'])){
  $autoload=__DIR__.'/../../vendor/autoload.php';
  if(!is_file($autoload))throw new \RuntimeException('Jalankan composer install untuk mengaktifkan Dompdf');
  require_once $autoload;
  $pdfHtml='<!doctype html><html lang="id"><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#111}h1{font-size:16px;margin:0 0 2px}.report-title-row{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}.report-subtitle{margin:0;font-size:12px}.report-status{padding:4px 8px;border:1px solid #555;font-size:10px;font-weight:700;white-space:nowrap}.report-meta{display:flex;gap:14px;flex-wrap:wrap;font-size:10px;margin:8px 0 12px;color:#333}table{width:100%;border-collapse:collapse;margin-bottom:14px}th,td{border:1px solid #555;padding:5px 6px;vertical-align:top}th{background:#eef2f7;text-align:left;font-size:10px}td.num,th.num{text-align:right}.report-table tfoot th{background:#eef3fb}.report-summary th{width:60%}.report-sign{margin-top:30px}</style></head><body>'.$doc.'</body></html>';
  $pdf=new \Dompdf\Dompdf();$pdf->loadHtml($pdfHtml);$pdf->setPaper('A4','landscape');$pdf->render();$pdf->stream('rekap-tagihan-semester-'.$sem.'-'.$year.'.pdf');return;
 }
 $pdfUrl='?'.http_build_query(['page'=>'reports','year'=>$year,'semester'=>$sem,'pdf'=>1]);
 $csvUrl='?'.http_build_query(['page'=>'reports','year'=>$year,'semester'=>$sem,'csv'=>1]);
 $this->layout('Laporan',function()use($year,$sem,$doc,$pdfUrl,$csvUrl,$finalized,$paid,$due,$remaining,$totalUsage,$totalBill,$paidPercent,$isEmpty,$periodLabel,$statusLabel,$monthTotals,$months,$monthNames,$meterRows,$yearOptions){
  echo '<div class="page-heading"><div><h1>Laporan</h1><p>Rekap tagihan gabungan Watermeter dan Flowmeter per semester.</p></div><div class="report-actions no-print d-flex flex-wrap gap-2"><button class="btn btn-primary" onclick="window.print()"><i class="bi bi-printer"></i> Print</button> <a class="btn btn-outline-primary" href="'.Security::e($pdfUrl).'"><i class="bi bi-file-earmark-pdf"></i> Download PDF</a> <a class="btn btn-outline-secondary" href="'.Security::e($csvUrl).'"><i class="bi bi-filetype-csv"></i> Download CSV</a></div></div>';
  if($isEmpty)echo '<div class="alert alert-info no-print"><i class="bi bi-info-circle"></i> Belum ada data pemakaian untuk <strong>Semester '.$sem.' '.$year.'</strong> ('.$periodLabel.'). Silakan pilih periode lain, atau <a href="?page=readings">isi pencatatan bulanan</a> / <a href="?page=import">import pencatatan</a> terlebih dahulu.</div>';
  echo '<div class="panel mb-3 report-filter no-print"><form class="row g-3 align-items-end" method="get"><input type="hidden" name="page" value="reports"><div class="col-6 col-md-3 col-xl-2"><label class="form-label" for="reportYear">Tahun</label><select class="form-select" id="reportYear" name="year">';
  foreach($yearOptions as $y)echo '<option value="'.$y.'" '.($y===$year?'selected':'').'>'.$y.'</option>';
  echo '</select></div><div class="col-6 col-md-4 col-xl-3"><label class="form-label" for="reportSemester">Semester</label><select class="form-select" id="reportSemester" name="semester"><option value="1" '.($sem===1?'selected':'').'>Semester 1 · Desember–Mei</option><option value="2" '.($sem===2?'selected':'').'>Semester 2 · Juni–November</option></select></div><div class="col-12 col-md-auto"><button class="btn btn-primary" type="submit"><i class="bi bi-funnel"></i> Tampilkan</button> <a class="btn btn-outline-secondary" href="?page=reports">Periode Saat Ini</a></div><div class="col-12 col-xl ms-xl-auto"><div class="report-filter-note"><i class="bi bi-calendar3"></i> Periode: <strong>'.Security::e($periodLabel).'</strong> <span class="report-status '.($finalized?'is-final':'is-draft').' ms-1">'.Security::e($statusLabel).'</span></div></div></form></div>';
  echo '<div class="row g-3 mb-3 report-stats no-print">';
  foreach([['Total pemakaian',number_format($totalUsage,2,',','.').' m³','bi-droplet','Total pemakaian seluruh Watermeter &amp; Flowmeter'],['Tagihan gabungan','Rp '.number_format($due,0,',','.'),'bi-receipt',($finalized?'Tagihan final semester':'Estimasi dari pencatatan (draft)')],['Sudah dibayar','Rp '.number_format($paid,0,',','.'),'bi-check2-circle',$paidPercent.'% dari total tagihan'],['Sisa tagihan','Rp '.number_format($remaining,0,',','.'),'bi-wallet2',($remaining<=0&&$due>0?'Tagihan lunas':'Belum dibayar')]] as $c){
   echo '<div class="col-6 col-xl-3"><div class="stat-card"><i class="bi '.Security::e($c[2]).'"></i><div><div class="muted small">'.Security::e($c[0]).'</div><strong>'.Security::e($c[1]).'</strong><div class="muted small">'.Security::e($c[3]).'</div></div></div></div>';
  }
  echo '</div>';
  echo '<div class="panel mb-3 report-progress no-print"><div class="d-flex justify-content-between align-items-center mb-2"><span class="muted small"><i class="bi bi-graph-up-arrow"></i> Progres pembayaran semester '.$sem.' '.$year.'</span><strong>'.$paidPercent.'% terbayar</strong></div><div class="progress" role="progressbar" aria-valuenow="'.$paidPercent.'" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width:'.$paidPercent.'%"></div></div></div>';
  echo '<div class="panel report">'.$doc.'</div>';
 });
}
private function sync():void {header('Content-Type: application/json');$token=(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'');if(!hash_equals(Security::csrf(),$token)){http_response_code(419);echo json_encode(['ok'=>false,'error'=>'Token tidak valid']);return;}$item=json_decode(file_get_contents('php://input'),true);if(!is_array($item)){http_response_code(400);echo json_encode(['ok'=>false,'error'=>'Payload tidak valid']);return;}try{$kind=(string)($item['condition']??'');if($kind==='rusak'){$item['condition']='tidak_ada';if(trim((string)($item['note']??''))==='')throw new \RuntimeException('Keterangan wajib diisi untuk kondisi rusak.');}$uuid=(string)($item['client_uuid']??'');$q=DB::p()->prepare('SELECT id FROM meter_readings WHERE client_uuid=?');$q->execute([$uuid]);$id=$q->fetchColumn();if(!$id){$month=(int)($item['month']??0);$year=(int)($item['year']??0);$billYear=$month===12?$year+1:$year;$semester=($month===12||($month>=1&&$month<=5))?1:2;$lock=DB::p()->prepare("SELECT COUNT(*) FROM semester_collective_bills WHERE year=? AND semester=? AND status='finalized'");$lock->execute([$billYear,$semester]);if($lock->fetchColumn())throw new \RuntimeException('Semester sudah difinalisasi; catatan bulanan terkunci.');$id=$this->saveReading($item);}if($kind==='rusak')DB::p()->prepare("UPDATE meter_readings SET condition_status='rusak' WHERE id=?")->execute([(int)$id]);echo json_encode(['ok'=>true,'client_uuid'=>$uuid,'id'=>(int)$id]);}catch(\Throwable $e){http_response_code(422);echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);}}
 private function saveReading(array $d):int {$db=DB::p();$mid=(int)$d['meter_id'];$period=sprintf('%04d-%02d',(int)$d['year'],(int)$d['month']);$q=$db->prepare('SELECT * FROM meters WHERE id=?');$q->execute([$mid]);$m=$q->fetch();if(!$m)throw new \RuntimeException('Meter tidak ditemukan');$q=$db->prepare("SELECT current_reading FROM meter_readings WHERE meter_id=? AND CONCAT(reading_year,'-',LPAD(reading_month,2,'0'))<? ORDER BY reading_year DESC,reading_month DESC LIMIT 1");$q->execute([$mid,$period]);$p=$q->fetchColumn();$prev=$p===false?(float)$m['initial_reading']:(float)$p;$kind=$d['condition'];$current=(float)($d['current_reading']??$prev);$usage=0;$estimated=0;$refs=[];if($kind==='normal'){$usage=$current-$prev;if($usage<0)throw new \RuntimeException('Angka meter invalid');}elseif($kind==='rusak'||$kind==='tidak_ada'){$current=$prev;if(empty($d['note']))throw new \RuntimeException('Keterangan wajib diisi untuk kondisi rusak atau tidak ada pemakaian');}else throw new \RuntimeException('Kondisi invalid');$q=$db->prepare('SELECT rate,factor_percent,contribution_percent FROM tariff_settings WHERE effective_from<=? ORDER BY effective_from DESC LIMIT 1');$q->execute([$period.'-01']);$tariff=$q->fetch();$rate=$tariff===false?(float)$m['tariff_tda']:(float)$tariff['rate'];$factor=$tariff===false?80.0:(float)$tariff['factor_percent'];$contribution=$tariff===false?15.0:(float)$tariff['contribution_percent'];$q=$db->prepare('INSERT INTO meter_readings(meter_id,reading_month,reading_year,recorded_at,previous_reading,current_reading,usage_m3,condition_status,is_estimated,estimate_refs,tariff_tda,factor_percent,contribution_percent,recorded_by,note,client_uuid) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');$q->execute([$mid,$d['month'],$d['year'],$d['recorded_at'],$prev,$current,$usage,$kind,$estimated,json_encode($refs),(float)$rate,$factor,$contribution,(int)Security::user()['id'],$d['note']??'',((trim((string)($d['client_uuid']??''))==='')?null:trim((string)$d['client_uuid']))]);return (int)$db->lastInsertId();}
 private function finalize(int $year,int $sem):void {
 $db=DB::p();$totalUsage=0.0;$totalBill=0.0;
 foreach($this->billRows($year,$sem) as $r){if(str_starts_with((string)$r['code'],'WM')||str_starts_with((string)$r['code'],'FM')){$totalUsage+=(float)$r['usage'];$totalBill+=(float)$r['bill'];}}
 $db->beginTransaction();
 try{
  $q=$db->prepare('SELECT * FROM semester_collective_bills WHERE year=? AND semester=? FOR UPDATE');$q->execute([$year,$sem]);$row=$q->fetch();
  if($row&&$row['status']==='finalized'){$db->commit();return;}
  $uid=(int)Security::user()['id'];
  if($row){$db->prepare("UPDATE semester_collective_bills SET total_usage=?,bill_amount=?,status='finalized',finalized_by=?,finalized_at=NOW() WHERE id=?")->execute([$totalUsage,$totalBill,$uid,(int)$row['id']]);}
  else{$db->prepare("INSERT INTO semester_collective_bills(year,semester,total_usage,bill_amount,status,finalized_by,finalized_at) VALUES(?,?,?,?,'finalized',?,NOW())")->execute([$year,$sem,$totalUsage,$totalBill,$uid]);}
  $db->prepare('INSERT INTO activity_logs(user_id,action,entity,details) VALUES(?,?,?,?)')->execute([$uid,'semester.finalize','semester_collective_bills',json_encode(['year'=>$year,'semester'=>$sem,'total_usage'=>$totalUsage,'bill_amount'=>$totalBill])]);
  $db->commit();
 }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
private function unfinalize(int $year,int $sem):void {
 $db=DB::p();$db->beginTransaction();
 try{
  $q=$db->prepare("SELECT id FROM semester_collective_bills WHERE year=? AND semester=? AND status='finalized' FOR UPDATE");$q->execute([$year,$sem]);$row=$q->fetch();
  if(!$row)throw new \RuntimeException('Tidak ada tagihan gabungan final untuk dibatalkan.');
  if($this->paidAmount($db,$year,$sem)>0)throw new \RuntimeException('Unfinalisasi ditolak karena pembayaran untuk semester ini sudah tercatat.');
  $db->prepare("UPDATE semester_collective_bills SET status='draft',finalized_by=NULL,finalized_at=NULL WHERE id=?")->execute([(int)$row['id']]);
  $db->prepare('INSERT INTO activity_logs(user_id,action,entity,details) VALUES(?,?,?,?)')->execute([(int)Security::user()['id'],'semester.unfinalize','semester_collective_bills',json_encode(['year'=>$year,'semester'=>$sem])]);
  $db->commit();
 }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
private function paidAmount(\PDO $db,int $year,int $sem):float {
 $q=$db->prepare("SELECT COALESCE((SELECT SUM(amount) FROM payment_batches WHERE year=? AND semester=? AND cancelled_at IS NULL),0)+COALESCE((SELECT SUM(p.amount) FROM payments p JOIN semester_bills b ON b.id=p.bill_id WHERE b.year=? AND b.semester=?),0)");$q->execute([$year,$sem,$year,$sem]);return (float)$q->fetchColumn();
}
private function billRows(int $year,int $sem):array {
 $db=DB::p();$meters=$db->query('SELECT id,code,name,size_inch,tariff_tda FROM meters ORDER BY code')->fetchAll();$periods=$this->periods($year,$sem);$ph=implode(',',array_fill(0,count($periods),'?'));$q=$db->prepare("SELECT r.id,r.meter_id,CONCAT(r.reading_year,'-',LPAD(r.reading_month,2,'0')) period,r.usage_m3,r.condition_status,r.tariff_tda,r.factor_percent,r.contribution_percent,m.code,m.size_inch FROM meter_readings r JOIN meters m ON m.id=r.meter_id WHERE CONCAT(r.reading_year,'-',LPAD(r.reading_month,2,'0')) IN ($ph) ORDER BY m.code,r.reading_year,r.reading_month");$q->execute($periods);$meterReadings=[];$watermeterGroups=[];foreach($q as $row){$meterReadings[(int)$row['meter_id']][]=$row;if(str_starts_with((string)$row['code'],'WM')){$key=$row['period'].'|'.$row['size_inch'];$watermeterGroups[$key][]=$row;}}$correctionQuery=$db->prepare("SELECT CONCAT(year,'-',LPAD(month,2,'0')) period,size_inch,usage_m3 FROM watermeter_month_corrections WHERE CONCAT(year,'-',LPAD(month,2,'0')) IN ($ph)");$correctionQuery->execute($periods);$corrections=[];foreach($correctionQuery as $row)$corrections[$row['period'].'|'.$row['size_inch']]=(float)$row['usage_m3'];$adjusted=[];
 foreach($watermeterGroups as $key=>$groupRows){$hasDamaged=false;$rawTotal=0.0;foreach($groupRows as $row){$rawTotal+=(float)$row['usage_m3'];if($row['condition_status']==='rusak')$hasDamaged=true;}if(!$hasDamaged||!array_key_exists($key,$corrections))continue;$remaining=round($corrections[$key],2);$count=count($groupRows);foreach($groupRows as $index=>$row){if($index===$count-1)$usage=$remaining;elseif($rawTotal>0)$usage=round($corrections[$key]*(float)$row['usage_m3']/$rawTotal,2);else $usage=round($corrections[$key]/$count,2);$adjusted[(int)$row['id']]=$usage;$remaining=round($remaining-$usage,2);}}
 $out=[];foreach($meters as $m){$values=[];$correctedPeriods=[];$rate=(float)$m['tariff_tda'];$bill=0.0;foreach($meterReadings[(int)$m['id']]??[] as $row){$id=(int)$row['id'];$usage=$adjusted[$id]??(float)$row['usage_m3'];$values[$row['period']]=$usage;if(array_key_exists($id,$adjusted))$correctedPeriods[$row['period']]=true;$rate=(float)$row['tariff_tda'];$bill+=$usage*((float)$row['factor_percent']/100)*$rate*((float)$row['contribution_percent']/100);}$total=array_sum($values);$out[]=['id'=>$m['id'],'code'=>$m['code'],'name'=>$m['name'],'size_inch'=>$m['size_inch'],'months'=>$values,'corrected_periods'=>$correctedPeriods,'has_correction'=>(bool)$correctedPeriods,'usage'=>$total,'rate'=>$rate,'bill'=>$bill];}return $out;
}
private function periods(int $year,int $sem):array {$start=$sem===1?new \DateTimeImmutable(($year-1).'-12-01'):new \DateTimeImmutable($year.'-06-01');$out=[];for($i=0;$i<6;$i++)$out[]=$start->modify('+'.$i.' month')->format('Y-m');return $out;}
 private function month(int $n):string {return ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'][$n]??'';}
 private function table(array $heads,array $rows):string {$h='<div class="table-responsive"><table class="table data-table table-hover align-middle"><thead><tr>';foreach($heads as $v)$h.='<th>'.Security::e($v).'</th>';$h.='</tr></thead><tbody>';foreach($rows as $r){$h.='<tr>';foreach($r as $v)$h.='<td>'.(str_contains((string)$v,'<a ')||str_contains((string)$v,'<span ')||str_contains((string)$v,'<button ')?$v:Security::e($v)).'</td>';$h.='</tr>';}$h.='</tbody></table></div>';return $h;}
 private function token():string{return '<input type="hidden" name="_csrf" value="'.Security::e(Security::csrf()).'">';}
 private function error(string $message):void {$this->layout('Terjadi kesalahan',function()use($message){echo '<div class="alert alert-danger">'.Security::e($message).'</div><a href="javascript:history.back()" class="btn btn-outline-primary">Kembali</a>';});}
 private function layout(string $title,callable $body):void {$user=Security::user();?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#1455c0"><meta name="csrf-token" content="<?= Security::e(Security::csrf()) ?>"><title><?= Security::e($title) ?> · PENCATAT METER AIR</title><link rel="manifest" href="manifest.json"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="https://cdn.datatables.net/2.1.8/css/dataTables.bootstrap5.min.css" rel="stylesheet"><link href="assets/app.css" rel="stylesheet"><script src="https://code.jquery.com/jquery-3.7.1.min.js"></script><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script><script src="https://cdn.datatables.net/2.1.8/js/dataTables.min.js"></script><script src="https://cdn.datatables.net/2.1.8/js/dataTables.bootstrap5.min.js"></script><script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script><script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script></head><body><?php if($user):?><aside class="sidebar"><a class="brand" href="?">💧 <span>Meter Air</span></a><div class="nav-caption">MENU UTAMA</div><?php foreach(['dashboard'=>'Dashboard','meters'=>'Master Meter Air','readings'=>'Pencatatan Bulanan','import'=>'Import Pencatatan','bills'=>'Tagihan Semester','payments'=>'Pembayaran','reports'=>'Laporan','tariffs'=>'Pengaturan Tarif'] as $route=>$label):?><a class="nav-link <?= $this->canAccess($route)?'':'d-none' ?> <?= ($_GET['page']??'dashboard')===$route?'active':'' ?>" href="?page=<?= $route ?>"><i class="bi <?= ['dashboard'=>'bi-grid','meters'=>'bi-speedometer2','readings'=>'bi-pencil-square','import'=>'bi-upload','bills'=>'bi-receipt','payments'=>'bi-cash-coin','reports'=>'bi-file-earmark-bar-graph','tariffs'=>'bi-sliders'][$route] ?>"></i><span><?= $label ?></span></a><?php endforeach?><?php if($user['role']==='administrator'):?><a class="nav-link" href="?page=users"><i class="bi bi-people"></i><span>Manajemen Pengguna</span></a><a class="nav-link" href="?page=access"><i class="bi bi-shield-lock"></i><span>Hak Akses Menu</span></a><?php endif?><a class="nav-link mt-auto" href="?page=logout"><i class="bi bi-box-arrow-right"></i><span>Logout</span></a></aside><main class="main"><header class="topbar"><button class="btn btn-light d-lg-none" id="menuToggle"><i class="bi bi-list"></i></button><span class="online-state" id="netState">● Online</span><span class="ms-auto"><?= Security::e($user['full_name']) ?> <small class="muted">· <?= Security::e($user['role']) ?></small></span></header><section class="content"><?php $body();?></section><footer class="app-footer"><span>&copy; <?= date('Y') ?> <?= Security::e(defined('APP_NAME')?APP_NAME:'PENCATAT METER AIR') ?></span><span>Versi <?= Security::e(defined('APP_VERSION')?APP_VERSION:'1.0.0') ?></span></footer></main><?php else:?><main class="login-page"><?php $body();?></main><?php endif?><script>$(function(){$('.data-table').DataTable({pageLength:25,language:{search:'Cari:',lengthMenu:'Tampilkan _MENU_',info:'_START_–_END_ dari _TOTAL_',zeroRecords:'Data tidak ditemukan',paginate:{first:'Awal',last:'Akhir',next:'Berikutnya',previous:'Sebelumnya'}}})});$('#menuToggle').on('click',()=>document.body.classList.toggle('nav-open'));function net(){let e=document.getElementById('netState');if(e)e.innerHTML=navigator.onLine?'● Online':'● Offline';}window.addEventListener('online',net);window.addEventListener('offline',net);net();if('serviceWorker'in navigator)navigator.serviceWorker.register('service-worker.js');</script><script src="assets/app.js"></script></body></html><?php }
}
