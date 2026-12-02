<?php
require_once __DIR__ . '/db.php';

$errors  = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name  = trim($_POST['full_name'] ?? '');
    $phone      = trim($_POST['phone'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $commission = trim($_POST['commission_rate'] ?? '');
    $service_ids = $_POST['service_ids'] ?? [];

    if ($full_name === '') {
        $errors[] = 'Укажите ФИО мастера';
    }
    if (!is_numeric($commission) || $commission < 0 || $commission > 1) {
        $errors[] = 'Процент от выручки — число от 0 до 1';
    }
    if (empty($service_ids)) {
        $errors[] = 'Отметьте хотя бы одну услугу';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("INSERT INTO employees (full_name, phone, email, commission_rate) VALUES (?, ?, ?, ?)");
            $st->execute([$full_name, $phone !== '' ? $phone : null, $email !== '' ? $email : null, $commission]);
            $empId = (int)$pdo->lastInsertId();

            $ins = $pdo->prepare("INSERT INTO employee_services (employee_id, service_id) VALUES (?, ?)");
            foreach ($service_ids as $sid) {
                $ins->execute([$empId, (int)$sid]);
            }
            $pdo->commit();
            $success = "Мастер № $empId добавлен вместе с услугами";
        } catch (PDOException $e) {
            $pdo->rollBack();
            $errors[] = 'Ошибка записи: ' . $e->getMessage();
        }
    }
}

$services = $pdo->query("SELECT id, name FROM services ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ru">
<head><meta charset="UTF-8"><title>Форма мастера</title>
<style>body{font-family:Arial;margin:40px} label{display:block;margin:4px 0} .err{color:red} .ok{color:green} fieldset{margin:10px 0;max-width:500px}</style>
</head>
<body>
<h1>Новый мастер СТО</h1>
<a href="index.php">← На главную</a>

<?php foreach ($errors as $e): ?>
    <p class="err"><?= htmlspecialchars($e) ?></p>
<?php endforeach; ?>
<?php if ($success): ?>
    <p class="ok"><?= htmlspecialchars($success) ?></p>
<?php endif; ?>

<form method="post">
    <fieldset>
        <legend>Данные мастера</legend>
        <label>ФИО: *<input type="text" name="full_name" required></label>
        <label>Телефон: <input type="text" name="phone" placeholder="+7..."></label>
        <label>E-mail: <input type="email" name="email"></label>
        <label>Процент от выручки (0–1): *<input type="number" step="0.01" min="0" max="1" name="commission_rate" value="0.40" required></label>
    </fieldset>

    <fieldset>
        <legend>Услуги, которые мастер может выполнять</legend>
        <?php foreach ($services as $s): ?>
            <label>
                <input type="checkbox" name="service_ids[]" value="<?= (int)$s['id'] ?>">
                <?= htmlspecialchars($s['name']) ?>
            </label>
        <?php endforeach; ?>
    </fieldset>

    <button type="submit">Сохранить мастера</button>
</form>
</body>
</html>