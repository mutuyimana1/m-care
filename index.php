<?php
include("inc/connect.php");
include("inc/password_security.php");

if (isset($_SESSION['u_id'])) { header('Location: home'); exit; }

if (empty($_SESSION['login_csrf'])) $_SESSION['login_csrf'] = bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['usn'], $_POST['pwd'])) {
    if (!isset($_POST['_csrf']) || !hash_equals($_SESSION['login_csrf'], (string)$_POST['_csrf'])) {
        $msge = 'Your sign-in session expired. Reload this page and try again.';
    } else {
    $identifier = trim($_POST['usn']);
    $query = $db->prepare("SELECT * FROM tbl_users WHERE usn = ? OR email = ? LIMIT 1");
    $query->execute([$identifier, $identifier]);
    $row = $query->fetch(PDO::FETCH_ASSOC);

    if (!$row || !verifyUserPassword($_POST['pwd'], $row['pwd'])) {
        $msge = "Incorrect Username or Password";
    } elseif ((int)$row['is_active'] === 0) {
        $msge = "Your account is not active. Please contact your administrator";
    } elseif ((int)$row['log_status'] !== 1) {
        $msge = "Your account is disabled. Please contact your administrator";
    } else {
        session_regenerate_id(true);
        $_SESSION['u_id']       = $row['u_id'];
        $_SESSION['firstname']  = $row['f_name'];
        $_SESSION['lastname']   = $row['l_name'];
        $_SESSION['email']      = $row['email'];
        $_SESSION['log_role']   = $row['log_role'];
        $_SESSION['facility_id'] = $row['facility_id'];
        $_SESSION['user_id']    = $row['u_id'];
        $_SESSION['username']   = $row['usn'];
        $_SESSION['sess_id']    = bin2hex(random_bytes(16));

        $today = date("Y-m-d H:i:s");
        $ip    = $_SERVER['REMOTE_ADDR'] ?? '';
        $fullName = trim($row['f_name'] . ' ' . $row['l_name']);

        $db->prepare("INSERT INTO tbl_user_session (sess_id,username,ip,time_login,status) VALUES (?,?,?,?,?)")
           ->execute([$_SESSION['sess_id'], $fullName, $ip, $today, 'ON']);
        $db->prepare("UPDATE tbl_users SET last_logged_in=? WHERE u_id=?")
           ->execute([$today, $row['u_id']]);

        $pwdStatus = $db->prepare("SELECT password_updated FROM tbl_password_updates WHERE user_id=? LIMIT 1");
        $pwdStatus->execute([$row['u_id']]);
        $passwordUpdated = (int)$pwdStatus->fetchColumn() === 1;
        $_SESSION['password_change_required'] = !$passwordUpdated;

        header('Location: ' . ($passwordUpdated ? 'home' : 'update_password'));
        exit;
    }
    }
}
?>
<!doctype html>
<html lang="<?php echo $uiLang === 'rw' ? 'rw' : 'en'; ?>">
<head>
    <meta charset="UTF-8">
    <title>M-CARE &mdash; Login</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#f2e6fc">
    <link rel="stylesheet" href="assets/vendor/font-awesome/css/font-awesome.css" />
    <style>
        :root{--navy:#211421;--blue:#8b46d6;--muted:#77747b;--line:#e2d6f0}
        *{box-sizing:border-box}body{margin:0;min-height:100vh;padding:34px;background:linear-gradient(160deg,#dcc4ff 0%,#f2e6fc 42%,#f8f1fd 100%);font-family:'DM Sans',Arial,sans-serif;color:var(--navy);display:grid;place-items:center}
        .login-shell{width:min(1120px,100%);min-height:570px;background:#fff;border-radius:20px;overflow:hidden;display:grid;grid-template-columns:42% 58%;box-shadow:0 28px 70px rgba(46,26,71,.18);position:relative}
        .login-panel{padding:56px clamp(30px,5.2vw,74px);display:flex;flex-direction:column;justify-content:center;position:relative;z-index:2;background:white}
        .brand{margin-bottom:36px}.brand a{display:inline-flex;align-items:center;text-decoration:none}.brand-logo{height:58px;width:auto;display:block}
        .login-heading{font:800 32px 'Manrope',sans-serif;margin:0 0 7px;color:#211421;letter-spacing:-.04em}.login-intro{font-size:14px;color:#77747b;margin:0 0 31px}.login-form label{display:block;font-size:12px;font-weight:700;margin:0 0 8px;color:#382a45}.field{margin-bottom:18px}.input-wrap{position:relative}.field-icon{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:#8c7b9e;font-size:14px;line-height:1;pointer-events:none}.login-input{width:100%;height:46px;padding:0 48px 0 42px;border:1px solid var(--line);border-radius:7px;outline:none;color:var(--navy);font:14px 'DM Sans',sans-serif;transition:.2s;background:#fff}.login-input::placeholder{color:#a6a3aa}.login-input:focus{border-color:#c486f8;box-shadow:0 0 0 3px rgba(196,134,248,.24)}.password-toggle{position:absolute;right:5px;top:50%;transform:translateY(-50%);height:34px;min-width:66px;padding:0 8px;display:flex;align-items:center;justify-content:center;gap:6px;border:0;border-radius:6px;background:#f8f1fd;color:#6f2dbd;font:600 12px 'DM Sans',sans-serif;cursor:pointer;transition:background .18s,color .18s}.password-toggle:hover{background:#f2e6fc;color:#4a1a8a}.password-toggle:focus-visible{outline:2px solid #c486f8;outline-offset:1px}.password-toggle i{font-size:14px;line-height:1}.password-input{padding-right:82px}.login-meta{display:flex;justify-content:flex-end;margin:-6px 0 20px}.login-meta a,.support a{color:#8b46d6;text-decoration:none;font-weight:600;font-size:12px}.btn-login{border:0;border-radius:7px;background:#8b46d6;color:#fff;width:100%;height:46px;font:700 14px 'DM Sans',sans-serif;box-shadow:0 7px 14px rgba(139,70,214,.28);cursor:pointer;transition:.2s}.btn-login:hover{background:#6f2dbd;transform:translateY(-1px)}.btn-login i{margin-left:7px}.login-error{border:1px solid #f2c6c6;border-radius:7px;background:#fff3f3;color:#9a3434;font-size:12px;padding:11px 12px;margin:-13px 0 19px;line-height:1.5}.login-foot{margin-top:25px;color:#8c7b9e;font-size:11px;display:flex;align-items:center;justify-content:center;gap:7px}.login-foot i{color:#8b46d6}.support{margin-top:17px;text-align:center;font-size:11px;color:#8c7b9e}
        .login-visual{position:relative;overflow:hidden;background:linear-gradient(145deg,#dcc4ff,#c486f8);min-height:570px}.login-visual:before{content:"";position:absolute;z-index:1;left:-120px;top:-4%;height:108%;width:230px;background:#fff;border-radius:0 52% 52% 0 / 0 38% 62% 0;box-shadow:12px 0 18px rgba(46,26,71,.11)}.login-visual img{position:absolute;width:100%;height:100%;inset:0;object-fit:cover}.visual-caption{position:absolute;right:30px;bottom:26px;z-index:2;width:250px;min-height:76px;background:rgba(255,255,255,.82);backdrop-filter:blur(9px);border:1px solid rgba(255,255,255,.85);border-radius:12px;padding:12px 16px;box-shadow:0 8px 25px rgba(46,26,71,.12)}.visual-caption strong{display:block;font:700 13px 'Manrope',sans-serif;color:#2e1a47;margin-bottom:3px}.visual-caption span{font-size:11px;color:#6e6478;line-height:1.5}.caption-sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
        @media(max-width:760px){body{padding:18px}.login-shell{grid-template-columns:1fr;min-height:unset;max-width:460px}.login-panel{padding:34px 30px 29px}.brand{margin-bottom:31px}.brand-logo{height:38px}.login-heading{font-size:29px}.login-visual{min-height:230px;grid-row:1}.login-visual:before{left:-5%;top:auto;bottom:-120px;width:110%;height:175px;border-radius:50% 50% 0 0}.login-visual img{object-fit:cover;object-position:center 40%}.visual-caption{right:14px;bottom:12px;padding:9px 12px}.visual-caption strong{font-size:12px}.visual-caption span{font-size:10px}}
        @media(max-width:380px){body{padding:10px}.login-panel{padding:28px 22px}.login-visual{min-height:190px}}
    </style>
</head>
<body>
<main class="login-shell">
    <section class="login-panel" aria-labelledby="login-title">
    <div class="brand"><a href="index.php" aria-label="M-CARE Home"><img src="assets/uploads/logo/mcare-logo.png" alt="M-CARE" class="brand-logo"></a></div>
    <h1 class="login-heading" id="login-title">Welcome back</h1>
    <p class="login-intro">Sign in to your care team workspace.</p>
    <?php if (!empty($msge)): ?>
        <div class="login-error" role="alert"><i class="fa fa-exclamation-circle"></i> <?php echo htmlspecialchars($msge); ?></div>
    <?php endif; ?>
    <form method="POST" class="login-form" autocomplete="on">
        <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars($_SESSION['login_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
        <div class="field"><label for="usn">Username or email</label><div class="input-wrap"><span class="field-icon"><i class="fa fa-user-o" aria-hidden="true"></i></span><input id="usn" type="text" name="usn" class="login-input" placeholder="Enter your username" autocomplete="username" required autofocus></div></div>
        <div class="field"><label for="pwd">Password</label><div class="input-wrap"><span class="field-icon"><i class="fa fa-lock" aria-hidden="true"></i></span><input id="pwd" type="password" name="pwd" class="login-input password-input" placeholder="Enter your password" autocomplete="current-password" required><button class="password-toggle" type="button" aria-label="Show password" onclick="togglePassword()"><i class="fa fa-eye" aria-hidden="true"></i><span>Show</span></button></div></div>
        <div class="login-meta"><a href="mailto:<?php echo htmlspecialchars($com_email, ENT_QUOTES, 'UTF-8'); ?>?subject=M-CARE%20account%20support">Need sign-in help?</a></div>
        <button type="submit" class="btn-login">Sign in <i class="fa fa-arrow-right" aria-hidden="true"></i></button>
    </form>
    <div class="login-foot"><i class="fa fa-shield" aria-hidden="true"></i> Authorized care team access</div>
    <div class="support">Need access? Contact your M-CARE administrator.</div>
    </section>
    <aside class="login-visual" aria-label="The Cherangany Hospital"><img src="https://thecheranganyhospital.com/wp-content/uploads/2024/08/The-Cherangany-Hospital-7.jpg" alt="The Cherangany Hospital"><div class="visual-caption"><strong>Care, connected.</strong><span>Supporting timely guidance and follow-up for mothers and care teams.</span></div></aside>
</main>
<script>
function togglePassword(){var p=document.getElementById('pwd'),b=document.querySelector('.password-toggle'),rw=<?=$uiLang==='rw'?'true':'false'?>;p.type=p.type==='password'?'text':'password';var show=p.type==='password';b.setAttribute('aria-label',show?(rw?'Erekana ijambo ry’ibanga':'Show password'):(rw?'Hisha ijambo ry’ibanga':'Hide password'));b.innerHTML=show?'<i class="fa fa-eye" aria-hidden="true"></i><span>Show</span>':'<i class="fa fa-eye-slash" aria-hidden="true"></i><span>Hide</span>';}
</script>
</body>
</html>
