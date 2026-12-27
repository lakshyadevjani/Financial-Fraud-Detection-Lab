<?php
require_once __DIR__ . '/bootstrap.php';
$username=getenv('OPERATOR_USERNAME');
$hash=getenv('OPERATOR_PASSWORD_HASH');
if (!$username || !$hash || password_get_info($hash)['algo'] === null) { http_response_code(503); exit('Configure operator credentials first.'); }
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    require_post_csrf();
    $attempts=$_SESSION['attempts'] ?? ['count'=>0,'until'=>0];
    if (time()>$attempts['until']) $attempts=['count'=>0,'until'=>time()+900];
    if ($attempts['count']>=5) { http_response_code(429); $error='Try again later.'; }
    else {
        $attempts['count']++; $_SESSION['attempts']=$attempts;
        $password=$_POST['password'] ?? '';
        $valid=is_string($password) && strlen($password)<=72 && password_verify($password,$hash);
        if (is_string($_POST['username'] ?? null) && hash_equals($username,$_POST['username']) && $valid) {
            session_regenerate_id(true); $_SESSION=['operator'=>true,'active_at'=>time(),'csrf'=>bin2hex(random_bytes(32))];
            header('Location: index.php',true,303); exit;
        }
        $error='Invalid credentials.';
    }
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Bank demo — operator login</title></head>
<body><main><h1>Capstone Bank — demo operator login</h1><p>Local educational simulation only.</p>
<?php if ($error) { echo '<p role="alert">'.html($error).'</p>'; } ?>
<form action="login.php" method="post"><?php csrf_field(); ?>
<label>Username <input name="username" autocomplete="username" required></label>
<label>Password <input type="password" name="password" autocomplete="current-password" required maxlength="72"></label><button>Sign in</button>
</form></main></body></html>
