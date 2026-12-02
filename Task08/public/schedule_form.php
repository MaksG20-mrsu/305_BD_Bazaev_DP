<?php
require_once __DIR__ . '/db.php';

$errors  = [];
$success = '';
$days = ['Понедельник','Вторник','Среда','Четверг','Пятница','Суббота','Воскресенье'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $empId   = (int)($_POST['employee_id'] ?? 0);
    $dow     = (int)($_POST['day_of_week'] ?? -1);
    $start   = trim($_POST['start_time'] ?? '');
    $end     = trim($_POST['end_time'] ?? '');
    $working = isset($_POST['is_working_day']) ? 1 : 0;

    if ($empId <= 0)  $errors[] = 'Выберите мастера';
    if ($dow < 0 || $dow > 6) $errors[] = 'Выберите день недели';
    if ($working && ($start === '' || $end === '' || $end <= $start)) {
        $errors[] = 'Для рабочего дня конец смены должен быть позже начала';
    }
    if (!$working) { $start = null; $end = null; }

    if (!$errors) {
        try {
            $st = $pdo->prepare("INSERT OR REPLACE INTO schedules (employee_id, day_of_week, start_time, end_time, is_working_day) VALUES (?, ?, ?, ?, ?)");
            $st->execute([$empId, $dow, $start, $end, $working]);
            $success = 'График сохранён';
        } catch (PDOException $e) {
            $errors[] = 'Ошибка записи: ' . $e->getMessage();
        }
    }
}

$employees = $pdo->query("SELECT id, full_name FROM employees WHERE dismissal_date IS NULL ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ru">
<head><meta charset="UTF-8"><title>График работы</title>
<style>body{font-family:Arial;margin:40px} label{display:block;margin:4px 0} .err{color:red} .ok{color:green} fieldset{max-width:500px}</style>
</head>
<body>
<h1>График работы мастера</h1>
<a href="index.php">← На главную</a>

<?php foreach ($errors as $e): ?>
    <p class="err"><?= htmlspecialchars($e) ?></p>
<?php endforeach; ?>
<?php if ($success): ?>
    <p class="ok"><?= htmlspecialchars($success) ?></p>
<?php endif; ?>

<form method="post">
    <fieldset>
        <label>Мастер: *
            <select name="employee_id" required>
                <option value="">— выберите —</option>
                <?php foreach ($employees as $e): ?>
                    <option value="<?= (int)$e['id'] ?>"><?= htmlspecialchars($e['full_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>День недели: *
            <select name="day_of_week" required>
                <?php foreach ($days as $i => $d): ?>
                    <option value="<?= $i ?>"><?= $d ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label><input type="checkbox" name="is_working_day" value="1" checked> Рабочий день</label>
        <label>Начало смены: <input type="time" name="start_time" value="09:00"></label>
        <label>Конец смены: <input type="time" name="end_time" value="18:00"></label>
    </fieldset>
    <button type="submit">Сохранить график</button>
</form>
</body>
</html>