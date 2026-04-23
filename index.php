<?php
// Конфигурация базы данных — замените на реальные данные хостинга!
$host = 'localhost';
$user = 'u82271';    // ваше полное имя пользователя БД
$password = '5648537';       // пароль пользователя БД
$dbname = 'u82271';     // полное имя базы данных

// Подключение к MySQL
$mysqli = new mysqli($host, $user, $password);
if ($mysqli->connect_error) {
    die("Ошибка подключения: " . $mysqli->connect_error);
}

// Создание базы данных, если не существует (если у пользователя есть права)
$mysqli->query("CREATE DATABASE IF NOT EXISTS $dbname");
$mysqli->select_db($dbname);

// Создание таблиц, если не существуют
$mysqli->query("
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    fio VARCHAR(150) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    email VARCHAR(100) NOT NULL,
    birth_date DATE NOT NULL,
    gender ENUM('male', 'female', 'other') NOT NULL,
    biography TEXT,
    contract_accepted BOOLEAN NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

$mysqli->query("
CREATE TABLE IF NOT EXISTS languages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) UNIQUE NOT NULL
)");

$mysqli->query("
CREATE TABLE IF NOT EXISTS user_languages (
    user_id INT NOT NULL,
    language_id INT NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE CASCADE,
    PRIMARY KEY (user_id, language_id)
)");

// Предопределённый список языков
$languagesList = [
    'Pascal', 'C', 'C++', 'JavaScript', 'PHP', 'Python',
    'Java', 'Haskell', 'Clojure', 'Prolog', 'Scala', 'Go'
];

// Заполнение таблицы languages, если пусто
$result = $mysqli->query("SELECT COUNT(*) as cnt FROM languages");
$row = $result->fetch_assoc();
if ($row['cnt'] == 0) {
    $stmt = $mysqli->prepare("INSERT INTO languages (name) VALUES (?)");
    foreach ($languagesList as $lang) {
        $stmt->bind_param("s", $lang);
        $stmt->execute();
    }
    $stmt->close();
}

// Получаем массив [id => name] и [name => id] для языков
$langNameToId = [];
$res = $mysqli->query("SELECT id, name FROM languages");
while ($row = $res->fetch_assoc()) {
    $langNameToId[$row['name']] = $row['id'];
}

// --- Функция для редиректа с сохранением ошибок и данных в куки ---
function redirectWithCookies($errors, $formData) {
    if (!empty($errors)) {
        setcookie('form_errors', json_encode($errors), 0, '/');
        setcookie('form_data', json_encode($formData), 0, '/');
    }
    header("Location: index.php");
    exit;
}

// --- Обработка POST запроса ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData = [
        'fio' => trim($_POST['fio'] ?? ''),
        'phone' => trim($_POST['phone'] ?? ''),
        'email' => trim($_POST['email'] ?? ''),
        'birth_date' => $_POST['birth_date'] ?? '',
        'gender' => $_POST['gender'] ?? '',
        'languages' => $_POST['languages'] ?? [],
        'biography' => trim($_POST['biography'] ?? ''),
        'contract' => isset($_POST['contract'])
    ];

    $errors = [];

    // 1. ФИО
    if (empty($formData['fio'])) {
        $errors['fio'] = 'ФИО обязательно для заполнения.';
    } elseif (strlen($formData['fio']) > 150) {
        $errors['fio'] = 'ФИО не должно превышать 150 символов.';
    } elseif (!preg_match('/^[a-zA-Zа-яА-ЯёЁ\s\-]+$/u', $formData['fio'])) {
        $errors['fio'] = 'ФИО может содержать только буквы (русские или английские), пробелы и дефисы.';
    }

    // 2. Телефон
    if (empty($formData['phone'])) {
        $errors['phone'] = 'Телефон обязателен для заполнения.';
    } elseif (!preg_match('/^[\+\-\d\s\(\)]{5,20}$/', $formData['phone'])) {
        $errors['phone'] = 'Допустимые символы: цифры, +, -, пробелы, круглые скобки. Длина от 5 до 20.';
    }

    // 3. Email
    if (empty($formData['email'])) {
        $errors['email'] = 'E-mail обязателен для заполнения.';
    } elseif (!preg_match('/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', $formData['email'])) {
        $errors['email'] = 'Введите корректный e-mail (например, name@domain.com).';
    }

    // 4. Дата рождения
    if (empty($formData['birth_date'])) {
        $errors['birth_date'] = 'Дата рождения обязательна.';
    } else {
        $date = DateTime::createFromFormat('Y-m-d', $formData['birth_date']);
        $today = new DateTime();
        if (!$date || $date > $today) {
            $errors['birth_date'] = 'Дата не может быть в будущем. Формат ГГГГ-ММ-ДД.';
        } elseif ($date < new DateTime('1900-01-01')) {
            $errors['birth_date'] = 'Дата слишком старая (после 1900 года).';
        }
    }

    // 5. Пол
    if (empty($formData['gender'])) {
        $errors['gender'] = 'Выберите пол.';
    } elseif (!in_array($formData['gender'], ['male', 'female', 'other'])) {
        $errors['gender'] = 'Некорректное значение пола.';
    }

    // 6. Языки
    if (empty($formData['languages'])) {
        $errors['languages'] = 'Выберите хотя бы один язык программирования.';
    } else {
        foreach ($formData['languages'] as $langName) {
            if (!isset($langNameToId[$langName])) {
                $errors['languages'] = 'Выбран недопустимый язык.';
                break;
            }
        }
    }

    // 7. Биография
    if (strlen($formData['biography']) > 2000) {
        $errors['biography'] = 'Биография не должна превышать 2000 символов.';
    } elseif (!empty($formData['biography']) && !preg_match('/^[a-zA-Zа-яА-ЯёЁ0-9\s\.,!?\-:;()"\']+$/u', $formData['biography'])) {
        $errors['biography'] = 'Биография может содержать буквы, цифры, пробелы и знаки пунктуации (. , ! ? - : ; ( ) " \')';
    }

    // 8. Контракт
    if (!$formData['contract']) {
        $errors['contract'] = 'Вы должны подтвердить ознакомление с контрактом.';
    }

    // Если есть ошибки – редирект с куками
    if (!empty($errors)) {
        redirectWithCookies($errors, $formData);
    }

    // --- Сохранение в БД ---
    $mysqli->begin_transaction();
    try {
        $stmt = $mysqli->prepare("INSERT INTO users (fio, phone, email, birth_date, gender, biography, contract_accepted) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $contractBool = $formData['contract'] ? 1 : 0;
        $stmt->bind_param("ssssssi", $formData['fio'], $formData['phone'], $formData['email'], $formData['birth_date'], $formData['gender'], $formData['biography'], $contractBool);
        $stmt->execute();
        $userId = $mysqli->insert_id;
        $stmt->close();

        $stmtLang = $mysqli->prepare("INSERT INTO user_languages (user_id, language_id) VALUES (?, ?)");
        foreach ($formData['languages'] as $langName) {
            $langId = $langNameToId[$langName];
            $stmtLang->bind_param("ii", $userId, $langId);
            $stmtLang->execute();
        }
        $stmtLang->close();

        $mysqli->commit();

        // --- УСПЕХ: сохраняем данные в куки на 1 год ---
        $saveData = [
            'fio' => $formData['fio'],
            'phone' => $formData['phone'],
            'email' => $formData['email'],
            'birth_date' => $formData['birth_date'],
            'gender' => $formData['gender'],
            'languages' => $formData['languages'],
            'biography' => $formData['biography'],
            'contract' => $formData['contract']
        ];
        setcookie('saved_form_data', json_encode($saveData), time() + 365 * 86400, '/');

        // Редирект без параметра, но с сообщением в куке (опционально)
        setcookie('success_message', 'Данные успешно сохранены!', 0, '/');
        header("Location: index.php");
        exit;
    } catch (Exception $e) {
        $mysqli->rollback();
        $errors['db'] = 'Ошибка при сохранении: ' . $e->getMessage();
        redirectWithCookies($errors, $formData);
    }
}

// --- GET-запрос: извлекаем данные из кук ---

$errors = [];
$formData = [];

// Временные куки (после ошибок)
if (isset($_COOKIE['form_errors'])) {
    $errors = json_decode($_COOKIE['form_errors'], true);
    if (!is_array($errors)) $errors = [];
    setcookie('form_errors', '', 1, '/'); // удаляем
}
if (isset($_COOKIE['form_data'])) {
    $formData = json_decode($_COOKIE['form_data'], true);
    if (!is_array($formData)) $formData = [];
    setcookie('form_data', '', 1, '/');
}

// Если временных данных нет, но есть долгосрочная кука (успешное сохранение ранее)
if (empty($formData) && isset($_COOKIE['saved_form_data'])) {
    $savedData = json_decode($_COOKIE['saved_form_data'], true);
    if (is_array($savedData)) {
        $formData = $savedData;
    }
}

// Сообщение об успехе (если есть)
$successMessage = '';
if (isset($_COOKIE['success_message'])) {
    $successMessage = htmlspecialchars($_COOKIE['success_message']);
    setcookie('success_message', '', 1, '/');
}

// Подготовка данных для чекбоксов
if (!isset($formData['languages'])) $formData['languages'] = [];
if (!isset($formData['contract'])) $formData['contract'] = false;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Анкета разработчика</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Roboto, sans-serif;
            background: #eef2f7;
            padding: 40px 20px;
        }
        .form-container {
            max-width: 950px;
            margin: 0 auto;
            background: white;
            border-radius: 12px;
            box-shadow: 0 8px 20px rgba(0,0,0,0.08);
        }
        .form-header {
            background: #2c3e50;
            padding: 24px 32px;
            text-align: center;
            border-bottom: 1px solid #e0e6ed;
        }
        .form-header h1 { color: white; font-size: 1.8rem; font-weight: 500; }
        .form-header p { color: #bdc3c7; margin-top: 6px; }
        .form-body { padding: 32px 40px; }
        .form-group {
            margin-bottom: 20px;
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }
        .form-group label {
            width: 180px;
            font-weight: 600;
            color: #2c3e50;
            padding-top: 10px;
        }
        .required-star { color: #c0392b; margin-left: 2px; }
        .field-wrapper { flex: 1; min-width: 200px; }
        input, select, textarea {
            width: 100%;
            padding: 10px 14px;
            border: 1px solid #ccd7e4;
            border-radius: 8px;
            font-size: 0.95rem;
            background: white;
        }
        input:focus, select:focus, textarea:focus {
            border-color: #3498db;
            outline: none;
            box-shadow: 0 0 0 3px rgba(52,152,219,0.2);
        }
        .error-input { border: 2px solid #e74c3c !important; background-color: #fff9f9; }
        .radio-group {
            display: flex;
            gap: 28px;
            padding: 6px 0;
            flex-wrap: wrap;
        }
        .radio-group label { width: auto; font-weight: 500; display: flex; align-items: center; gap: 8px; }
        input[type="radio"] { width: 18px; height: 18px; accent-color: #2c3e50; }
        .languages-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
            gap: 10px;
            background: #f9fbfd;
            padding: 12px 16px;
            border-radius: 10px;
            border: 1px solid #ccd7e4;
        }
        .lang-check { display: flex; align-items: center; gap: 8px; cursor: pointer; }
        .lang-check input { width: 18px; height: 18px; margin: 0; }
        .contract-check {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 20px 0 12px;
            background: #f4f7fa;
            padding: 12px 18px;
            border-radius: 40px;
        }
        .contract-check input { width: 20px; height: 20px; accent-color: #2c3e50; }
        .contract-check label { font-weight: 500; width: auto; }
        .btn-save {
            background: #2c3e50;
            color: white;
            border: none;
            padding: 12px 24px;
            font-size: 1rem;
            font-weight: 500;
            border-radius: 40px;
            cursor: pointer;
            width: 100%;
            margin-top: 20px;
        }
        .btn-save:hover { background: #1e2b38; }
        .error-msg { color: #e74c3c; font-size: 0.8rem; margin-top: 5px; display: block; }
        .error-list {
            background: #fef2f2;
            border-left: 4px solid #e74c3c;
            padding: 12px 20px;
            border-radius: 8px;
            margin-bottom: 25px;
        }
        .success-msg {
            background: #e8f8f5;
            border-left: 4px solid #27ae60;
            padding: 12px 20px;
            border-radius: 8px;
            color: #1e8449;
            margin-bottom: 25px;
        }
        @media (max-width: 700px) {
            .form-group { flex-direction: column; }
            .form-group label { width: 100%; padding-top: 0; }
            .form-body { padding: 24px 20px; }
        }
        footer {
            text-align: center;
            padding: 16px;
            background: #f8fafc;
            font-size: 0.75rem;
            color: #7f8c8d;
            border-top: 1px solid #e0e6ed;
        }
    </style>
</head>
<body>
<div class="form-container">
    <div class="form-header">
        <h1>Регистрационная анкета разработчика</h1>
        <p>Заполните все обязательные поля</p>
    </div>
    <div class="form-body">
        <?php if (!empty($errors)): ?>
            <div class="error-list">
                <strong>Исправьте следующие ошибки:</strong>
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?= htmlspecialchars($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($successMessage): ?>
            <div class="success-msg"><?= $successMessage ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <!-- ФИО -->
            <div class="form-group">
                <label>ФИО <span class="required-star">*</span></label>
                <div class="field-wrapper">
                    <input type="text" name="fio" value="<?= htmlspecialchars($formData['fio'] ?? '') ?>" class="<?= isset($errors['fio']) ? 'error-input' : '' ?>">
                    <?php if (isset($errors['fio'])): ?>
                        <div class="error-msg"><?= htmlspecialchars($errors['fio']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Телефон -->
            <div class="form-group">
                <label>Телефон <span class="required-star">*</span></label>
                <div class="field-wrapper">
                    <input type="tel" name="phone" value="<?= htmlspecialchars($formData['phone'] ?? '') ?>" class="<?= isset($errors['phone']) ? 'error-input' : '' ?>">
                    <?php if (isset($errors['phone'])): ?>
                        <div class="error-msg"><?= htmlspecialchars($errors['phone']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Email -->
            <div class="form-group">
                <label>E-mail <span class="required-star">*</span></label>
                <div class="field-wrapper">
                    <input type="email" name="email" value="<?= htmlspecialchars($formData['email'] ?? '') ?>" class="<?= isset($errors['email']) ? 'error-input' : '' ?>">
                    <?php if (isset($errors['email'])): ?>
                        <div class="error-msg"><?= htmlspecialchars($errors['email']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Дата рождения -->
            <div class="form-group">
                <label>Дата рождения <span class="required-star">*</span></label>
                <div class="field-wrapper">
                    <input type="date" name="birth_date" value="<?= htmlspecialchars($formData['birth_date'] ?? '') ?>" class="<?= isset($errors['birth_date']) ? 'error-input' : '' ?>">
                    <?php if (isset($errors['birth_date'])): ?>
                        <div class="error-msg"><?= htmlspecialchars($errors['birth_date']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Пол -->
            <div class="form-group">
                <label>Пол <span class="required-star">*</span></label>
                <div class="field-wrapper">
                    <div class="radio-group">
                        <label><input type="radio" name="gender" value="male" <?= (isset($formData['gender']) && $formData['gender'] === 'male') ? 'checked' : '' ?>> Мужской</label>
                        <label><input type="radio" name="gender" value="female" <?= (isset($formData['gender']) && $formData['gender'] === 'female') ? 'checked' : '' ?>> Женский</label>
                        <label><input type="radio" name="gender" value="other" <?= (isset($formData['gender']) && $formData['gender'] === 'other') ? 'checked' : '' ?>> Другой</label>
                    </div>
                    <?php if (isset($errors['gender'])): ?>
                        <div class="error-msg"><?= htmlspecialchars($errors['gender']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Языки -->
            <div class="form-group">
                <label>Любимые языки <span class="required-star">*</span></label>
                <div class="field-wrapper">
                    <div class="languages-grid">
                        <?php foreach ($languagesList as $lang): ?>
                            <label class="lang-check">
                                <input type="checkbox" name="languages[]" value="<?= htmlspecialchars($lang) ?>"
                                    <?= (isset($formData['languages']) && in_array($lang, $formData['languages'])) ? 'checked' : '' ?>>
                                <?= htmlspecialchars($lang) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <?php if (isset($errors['languages'])): ?>
                        <div class="error-msg"><?= htmlspecialchars($errors['languages']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Биография -->
            <div class="form-group">
                <label>Биография</label>
                <div class="field-wrapper">
                    <textarea name="biography" rows="4" class="<?= isset($errors['biography']) ? 'error-input' : '' ?>"><?= htmlspecialchars($formData['biography'] ?? '') ?></textarea>
                    <?php if (isset($errors['biography'])): ?>
                        <div class="error-msg"><?= htmlspecialchars($errors['biography']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Контракт -->
            <div class="contract-check">
                <input type="checkbox" name="contract" id="contract" <?= (!empty($formData['contract'])) ? 'checked' : '' ?>>
                <label for="contract">Ознакомлен(а) с условиями контракта <span class="required-star">*</span></label>
            </div>
            <?php if (isset($errors['contract'])): ?>
                <div class="error-msg" style="margin-top:-10px; margin-bottom:15px;"><?= htmlspecialchars($errors['contract']) ?></div>
            <?php endif; ?>

            <button type="submit" class="btn-save">Сохранить анкету</button>
        </form>
    </div>
    <footer>Все данные защищены. После успешного сохранения форма запомнит введённые значения на год.</footer>
</div>
</body>
</html>
