<?php
require_once __DIR__ . '/db.php';

$errors  = [];
$success = '';

// --- Каскад: услуга -> мастер -> дата -> свободное время ---
$service_id  = (int)($_GET['service_id']  ?? $_POST['service_id']  ?? 0);
$employee_id = (int)($_GET['employee_id'] ?? $_POST['employee_id'] ?? 0);
$work_date   = trim($_GET['work_date']   ?? $_POST['work_date']   ?? '');

$services = $pdo->query("SELECT id, name, duration_min FROM services ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

// Мастера, оказывающие выбранную услугу (только работающие)
$masters = [];
if ($service_id > 0) {
    $st = $pdo->prepare("SELECT e.id, e.full_name FROM employees e
                         JOIN employee_services es ON es.employee_id = e.id
                         WHERE es.service_id = ? AND e.dismissal_date IS NULL
                         ORDER BY e.full_name");
    $st->execute([$service_id]);
    $masters = $st->fetchAll(PDO::FETCH_ASSOC);
    // Если выбранный мастер не оказывает услугу — сбрасываем
    if (!in_array($employee_id, array_column($masters, 'id'), true)) {
        $employee_id = 0;
    }
}

// Свободные слоты времени по графику мастера на выбранную дату
$slots = [];
if ($service_id > 0 && $employee_id > 0 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $work_date) && strtotime($work_date)) {
    $dow = (int)date('N', strtotime($work_date)) - 1;   // 0 = понедельник
    $st = $pdo->prepare("SELECT start_time, end_time FROM schedules
                         WHERE employee_id = ? AND day_of_week = ? AND is_working_day = 1");
    $st->execute([$employee_id, $dow]);
    $sch = $st->fetch(PDO::FETCH_ASSOC);

    if ($sch) {
        $st = $pdo->prepare("SELECT duration_min FROM services WHERE id = ?");
        $st->execute([$service_id]);
        $dur = max(15, (int)$st->fetchColumn());

        $st = $pdo->prepare("SELECT strftime('%H:%M', appointment_datetime) AS t FROM appointments
                             WHERE employee_id = ? AND DATE(appointment_datetime) = ? AND status != 'cancelled'");
        $st->execute([$employee_id, $work_date]);
        $booked = array_column($st->fetchAll(PDO::FETCH_ASSOC), 't');

        $t = strtotime($sch['start_time']);
        $endT = strtotime($sch['end_time']);
        while ($t + $dur * 60 <= $endT) {
            $hm = date('H:i', $t);
            if (!in_array($hm, $booked, true)) {
                $slots[] = $hm;
            }
            $t += $dur * 60;
        }
    }
}

// Клиенты и автомобили для формы
$clients = $pdo->query("SELECT id, full_name FROM clients ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);
$cars = $pdo->query("SELECT c.id, c.brand, c.model, c.license_plate, cl.full_name AS owner
                     FROM cars c JOIN clients cl ON cl.id = c.client_id
                     ORDER BY cl.full_name")->fetchAll(PDO::FETCH_ASSOC);

// --- Сохранение записи ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $work_time = trim($_POST['work_time'] ?? '');
    $client_id = (int)($_POST['client_id'] ?? 0);
    $car_id    = (int)($_POST['car_id'] ?? 0);

    if ($service_id <= 0)  $errors[] = 'Выберите услугу';
    if ($employee_id <= 0) $errors[] = 'Выберите мастера';
    if ($work_date === '' || $work_time === '') $errors[] = 'Выберите дату и время';
    if (!in_array($work_time, $slots, true) && $slots) $errors[] = 'Выбранное время уже занято';
    if ($client_id <= 0) $errors[] = 'Выберите клиента';
    if ($car_id <= 0)    $errors[] = 'Выберите автомобиль';

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("INSERT INTO appointments (client_id, employee_id, car_id, appointment_datetime, status)
                                 VALUES (?, ?, ?, ?, 'scheduled')");
            $st->execute([$client_id, $employee_id, $car_id, "$work_date $work_time:00"]);
            $apptId = (int)$pdo->lastInsertId();

            $st = $pdo->prepare("SELECT price FROM services WHERE id = ?");
            $st->execute([$service_id]);
            $price = (float)$st->fetchColumn();

            $st = $pdo->prepare("INSERT INTO appointment_services (appointment_id, service_id, actual_price) VALUES (?, ?, ?)");
            $st->execute([$apptId, $service_id, $price]);
            $pdo->commit();
            $success = "Создана предварительная запись № $apptId на $work_date $work_time";
        } catch (PDOException $e) {
            $pdo->rollBack();
            $errors[] = 'Ошибка записи: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head><meta charset="UTF-8"><title>Предварительная запись</title>
<style>body{font-family:Arial;margin:40px} label{display:block;margin:6px 0} .err{color:red} .ok{color:green} fieldset{max-width:520px;margin:10px 0}</style>
</head>
<body>
<h1>Предварительная запись к мастеру</h1>
<a href="index.php">← На главную</a>

<?php foreach ($errors as $e): ?>
    <p class="err"><?= htmlspecialchars($e) ?></p>
<?php endforeach; ?>
<?php if ($success): ?>
    <p class="ok"><?= htmlspecialchars($success) ?></p>
<?php endif; ?>

<!-- Шаг 1-3: каскадный выбор (GET-форма перезагружает страницу) -->
<form method="get">
    <fieldset>
        <legend>Шаг 1–3: услуга, мастер, дата</legend>
        <label>Услуга: *
            <select name="service_id" onchange="this.form.submit()">
                <option value="">— выберите услугу —</option>
                <?php foreach ($services as $s): ?>
                    <option value="<?= (int)$s['id'] ?>" <?= $service_id === (int)$s['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($s['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <?php if ($service_id > 0): ?>
        <label>Мастер (оказывает эту услугу): *
            <select name="employee_id" onchange="this.form.submit()">
                <option value="">— выберите мастера —</option>
                <?php foreach ($masters as $m): ?>
                    <option value="<?= (int)$m['id'] ?>" <?= $employee_id === (int)$m['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($m['full_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php endif; ?>

        <?php if ($employee_id > 0): ?>
        <label>Дата визита: *
            <input type="date" name="work_date" value="<?= htmlspecialchars($work_date) ?>" onchange="this.form.submit()">
        </label>
        <?php endif; ?>
        <button type="submit">Обновить доступное время</button>
    </fieldset>
</form>

<?php if ($slots): ?>
<!-- Шаг 4: сохранение записи -->
<form method="post">
    <input type="hidden" name="service_id"  value="<?= $service_id ?>">
    <input type="hidden" name="employee_id" value="<?= $employee_id ?>">
    <input type="hidden" name="work_date"   value="<?= htmlspecialchars($work_date) ?>">

    <fieldset>
        <legend>Шаг 4: время, клиент, автомобиль</legend>
        <label>Свободное время: *
            <select name="work_time" required>
                <?php foreach ($slots as $slot): ?>
                    <option value="<?= $slot ?>"><?= $slot ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Клиент: *
            <select name="client_id" required>
                <option value="">— выберите —</option>
                <?php foreach ($clients as $c): ?>
                    <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['full_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Автомобиль: *
            <select name="car_id" required>
                <option value="">— выберите —</option>
                <?php foreach ($cars as $c): ?>
                    <option value="<?= (int)$c['id'] ?>">
                        <?= htmlspecialchars($c['brand'] . ' ' . $c['model'] . ' (' . $c['license_plate'] . ') — ' . $c['owner']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
    </fieldset>
    <button type="submit">Записать клиента</button>
</form>
<?php elseif ($employee_id > 0 && $work_date !== ''): ?>
    <p class="err">В выбранную дату мастер не работает или нет свободных окон.</p>
<?php endif; ?>
</body>
</html>