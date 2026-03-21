<?php
	session_start();

	$admin_user = getenv('ADMIN_USER') ?: 'admin';
	$admin_pass = getenv('ADMIN_PASS') ?: 'admin123';
	$flag = getenv('FLAG') ?: 'practice{default}';
	$flag_threshold = 5000;

	$users_file = '/tmp/users.json';

	function loadUsers() {
		global $users_file, $admin_pass, $flag_threshold;
		if (file_exists($users_file)) {
			return json_decode(file_get_contents($users_file), true);
		}
		return [
			'admin' => ['password' => $admin_pass, 'balance' => $flag_threshold]
		];
	}

	function saveUsers($data) {
		global $users_file;
		file_put_contents($users_file, json_encode($data));
	}

	$users = loadUsers();

	if (!isset($users['admin'])) {
		$users['admin'] = ['password' => $admin_pass, 'balance' => $flag_threshold];
		saveUsers($users);
	}

	$error_reg = '';
	$reg_success = false;
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
		$reg_user = trim($_POST['reg_username'] ?? '');
		$reg_pass = trim($_POST['reg_password'] ?? '');

		if ($reg_user === 'admin' || $reg_user === '') {
			$error_reg = 'Недопустимое имя пользователя.';
		} elseif (isset($users[$reg_user])) {
			$error_reg = 'Пользователь уже существует.';
		} elseif (strlen($reg_pass) < 4) {
			$error_reg = 'Пароль слишком короткий (минимум 4 символа).';
		} else {
			$users[$reg_user] = ['password' => $reg_pass, 'balance' => 0];
			saveUsers($users);
			$reg_success = true;
		}
	}

	$login_error = '';
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
		$login_user = $_POST['username'] ?? '';
		$login_pass = $_POST['password'] ?? '';
		if (isset($users[$login_user]) && $users[$login_user]['password'] === $login_pass) {
			$_SESSION['user'] = $login_user;
		} else {
			$login_error = 'Неверный логин или пароль.';
		}
	}

	if (isset($_GET['logout'])) {
		session_destroy();
		header('Location: index.php');
		exit;
	}

	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['transfer'])
		&& isset($_SESSION['user']) && $_SESSION['user'] === 'admin') {
		$amount = (int)($_POST['amount'] ?? 0);
		$to = $_POST['to'] ?? '';
		if ($amount > 0 && isset($users[$to]) && $to !== 'admin') {
			$users[$to]['balance'] += $amount;
			saveUsers($users);
		}
	}

	$current_user = $_SESSION['user'] ?? null;
?>
<!DOCTYPE html>
<html>
<head>
	<title>Банк CTF</title>
	<link rel="stylesheet" href="style.css">
</head>
<body>
	<div class="container">
		<div class="bank-card">
			<div class="header">
				<h1>Банк CTF</h1>
				<?php if ($current_user): ?>
					<div class="badge">Пользователь: <?php echo htmlspecialchars($current_user); ?></div>
				<?php endif; ?>
			</div>

			<?php if ($current_user): ?>
				<div class="balance">
					<span class="balance-label">Ваш баланс:</span>
					<span class="balance-amount"><?php echo $users[$current_user]['balance']; ?> ₽</span>
				</div>
			<?php else: ?>
				<div class="balance">
					<span class="balance-label">Баланс администратора:</span>
					<span class="balance-amount"><?php echo $users['admin']['balance']; ?> ₽</span>
				</div>
				<div class="info-block">
					<p>Получите <strong><?php echo $flag_threshold; ?></strong> на свой счёт и флаг ваш.</p>
				</div>
			<?php endif; ?>

			<?php if (!$current_user): ?>
				<div class="login-form">
					<h2>Вход</h2>
					<?php if ($login_error): ?>
						<div class="error-msg"><?php echo htmlspecialchars($login_error); ?></div>
					<?php endif; ?>
					<form method="POST">
						<input type="hidden" name="login" value="1">
						<input type="text" name="username" placeholder="Логин" required>
						<input type="password" name="password" placeholder="Пароль" required>
						<button type="submit">Войти</button>
					</form>
				</div>

				<div class="login-form">
					<h2>Регистрация</h2>
					<?php if ($error_reg): ?>
						<div class="error-msg"><?php echo htmlspecialchars($error_reg); ?></div>
					<?php endif; ?>
					<?php if ($reg_success): ?>
						<div class="success-msg">Аккаунт создан! Войдите.</div>
					<?php endif; ?>
					<form method="POST">
						<input type="hidden" name="register" value="1">
						<input type="text" name="reg_username" placeholder="Придумайте логин" required>
						<input type="password" name="reg_password" placeholder="Придумайте пароль" required>
						<button type="submit">Зарегистрироваться</button>
					</form>
				</div>

				<div class="hint-block">
					<p>Внутренняя система банка работает на хосте <code>web:80</code> —
					именно там в данный момент авторизован сотрудник банка.</p>
				</div>

			<?php elseif ($current_user === 'admin'): ?>
				<div class="transfer-form">
					<h2>Перевод средств</h2>
					<form method="POST" id="transferForm">
						<input type="hidden" name="transfer" value="1">
						<select name="to" required>
							<option value="">Выберите пользователя</option>
							<?php foreach(array_keys($users) as $username): ?>
								<?php if ($username !== 'admin'): ?>
									<option value="<?php echo htmlspecialchars($username); ?>">
										<?php echo htmlspecialchars($username); ?>
										(баланс: <?php echo $users[$username]['balance']; ?> ₽)
									</option>
								<?php endif; ?>
							<?php endforeach; ?>
						</select>
						<input type="number" name="amount" placeholder="Сумма (₽)" min="1" required>
						<button type="submit" class="transfer-btn">Перевести</button>
					</form>
				</div>

				<div class="history">
					<h3>Балансы пользователей:</h3>
					<ul>
						<?php foreach($users as $name => $info): ?>
							<?php if ($name !== 'admin'): ?>
								<li><?php echo htmlspecialchars($name); ?>: <?php echo $info['balance']; ?> ₽</li>
							<?php endif; ?>
						<?php endforeach; ?>
					</ul>
				</div>

			<?php else: ?>
				<div class="transfer-form user-view">
					<div class="mock-form">
						<label>Получатель:</label>
						<select disabled>
							<option>Выберите пользователя</option>
							<?php foreach(array_keys($users) as $username): ?>
								<?php if ($username !== 'admin'): ?>
									<option><?php echo htmlspecialchars($username); ?></option>
								<?php endif; ?>
							<?php endforeach; ?>
						</select>
						<label>Сумма (₽):</label>
						<input type="number" disabled placeholder="Например: <?php echo $flag_threshold; ?>">
						<button disabled class="transfer-btn" style="opacity:0.5;cursor:not-allowed;">Перевести (только для admin)</button>
					</div>
					<h2>Так выглядит форма перевода у администратора</h2>
					<p class="hint-text">Выше расположен интерфейс, аналогичный тому, что видит администратор. Изучите его, чтобы понять, как строить эксплойт.</p>
					<p class="hint-text" style="margin-top:14px;">
						Цель: заставить администратора выполнить перевод <?php echo $flag_threshold; ?> на ваш аккаунт 
						<code><?php echo htmlspecialchars($current_user); ?></code>.
					</p>
				</div>
			<?php endif; ?>

			<?php if ($current_user && $current_user !== 'admin' && isset($users[$current_user])): ?>
				<?php if ($users[$current_user]['balance'] >= $flag_threshold): ?>
					<div class="flag">
						<h3>Поздравляем! Вы получили <?php echo $flag_threshold; ?> ₽</h3>
						<code><?php echo htmlspecialchars($flag); ?></code>
					</div>
				<?php else: ?>
					<div class="info-block">
						<p>Вам нужно ещё <strong><?php echo ($flag_threshold - $users[$current_user]['balance']); ?> ₽</strong>
						для получения флага.</p>
					</div>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ($current_user): ?>
				<div class="logout">
					<a href="?logout=1">Выйти</a>
				</div>
			<?php endif; ?>
		</div>
	</div>
</body>
</html>