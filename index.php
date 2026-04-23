<?php
// Конфигурация базы данных
$host = 'localhost';
$user = 'root';
$password = '';
$dbname = 'form_db';

// Подключение к MySQL
$mysqli = new mysqli($host, $user, $password);
if ($mysqli->connect_error) {
    die("Ошибка подключения: " . $mysqli->connect_error);
}

// Создание базы данных, если не существует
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

// Получаем массив [id => name] для всех языков
$langMap = []; // id => name
$langNameToId = []; // name => id
$res = $mysqli->query("SELECT id, name FROM languages");
while ($row = $res->fetch_assoc()) {
    $langMap[$row['id']] = $row['name'];
    $langNameToId[$row['name']] = $row['id'];
}

// Обработка POST запроса
$errors = [];
$formData = [];
$successMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Сбор данных
    $formData['fio'] = trim($_POST['fio'] ?? '');
    $formData['phone'] = trim($_POST['phone'] ?? '');
    $formData['email'] = trim($_POST['email'] ?? '');
    $formData['birth_date'] = $_POST['birth_date'] ?? '';
    $formData['gender'] = $_POST['gender'] ?? '';
    $formData['languages'] = $_POST['languages'] ?? [];
    $formData['biography'] = trim($_POST['biography'] ?? '');
    $formData['contract'] = isset($_POST['contract']);

    // --- Валидация ---
    // 1. ФИО
    if (empty($formData['fio'])) {
        $errors['fio'] = 'ФИО обязательно для заполнения.';
    } elseif (mb_strlen($formData['fio']) > 150) {
        $errors['fio'] = 'ФИО не должно превышать 150 символов.';
    } elseif (!preg_match('/^[a-zA-Zа-яА-ЯёЁ\s\-]+$/u', $formData['fio'])) {
        $errors['fio'] = 'ФИО может содержать только буквы, пробелы и дефисы.';
    }

    // 2. Телефон
    if (empty($formData['phone'])) {
        $errors['phone'] = 'Телефон обязателен для заполнения.';
    } elseif (!preg_match('/^[\+\-\d\s\(\)]{5,20}$/', $formData['phone'])) {
        $errors['phone'] = 'Введите корректный номер телефона (цифры, +, -, пробелы, скобки).';
    }

    // 3. Email
    if (empty($formData['email'])) {
        $errors['email'] = 'E-mail обязателен для заполнения.';
    } elseif (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Введите корректный e-mail адрес.';
    }

    // 4. Дата рождения
    if (empty($formData['birth_date'])) {
        $errors['birth_date'] = 'Дата рождения обязательна.';
    } else {
        $date = DateTime::createFromFormat('Y-m-d', $formData['birth_date']);
        $today = new DateTime();
        if (!$date || $date > $today) {
            $errors['birth_date'] = 'Дата не может быть в будущем.';
        } elseif ($date < new DateTime('1900-01-01')) {
            $errors['birth_date'] = 'Дата слишком старая (после 1900 года).';
        }
    }

    // 5. Пол
    $allowedGenders = ['male', 'female', 'other'];
    if (empty($formData['gender'])) {
        $errors['gender'] = 'Выберите пол.';
    } elseif (!in_array($formData['gender'], $allowedGenders)) {
        $errors['gender'] = 'Некорректное значение пола.';
    }

    // 6. Языки программирования
    if (empty($formData['languages'])) {
        $errors['languages'] = 'Выберите хотя бы один язык программирования.';
    } else {
        foreach ($formData['languages'] as $langName) {
            if (!isset($langNameToId[$langName])) {
                $errors['languages'] = 'Выбран недопустимый язык программирования.';
                break;
            }
        }
    }

    // 7. Биография (необязательно, но проверим длину)
    if (mb_strlen($formData['biography']) > 2000) {
        $errors['biography'] = 'Биография не должна превышать 2000 символов.';
    }

    // 8. Чекбокс контракта
    if (!$formData['contract']) {
        $errors['contract'] = 'Вы должны подтвердить ознакомление с контрактом.';
    }

    // Если ошибок нет — сохраняем в БД
    if (empty($errors)) {
        $mysqli->begin_transaction();
        try {
            // Подготовленный запрос для users
            $stmt = $mysqli->prepare("INSERT INTO users (fio, phone, email, birth_date, gender, biography, contract_accepted) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $contractBool = $formData['contract'] ? 1 : 0;
            $stmt->bind_param("ssssssi", $formData['fio'], $formData['phone'], $formData['email'], $formData['birth_date'], $formData['gender'], $formData['biography'], $contractBool);
            $stmt->execute();
            $userId = $mysqli->insert_id;
            $stmt->close();

            // Вставка языков в user_languages
            $stmtLang = $mysqli->prepare("INSERT INTO user_languages (user_id, language_id) VALUES (?, ?)");
            foreach ($formData['languages'] as $langName) {
                $langId = $langNameToId[$langName];
                $stmtLang->bind_param("ii", $userId, $langId);
                $stmtLang->execute();
            }
            $stmtLang->close();

            $mysqli->commit();
            // Редирект для предотвращения повторной отправки
            header("Location: index.php?success=1");
            exit;
        } catch (Exception $e) {
            $mysqli->rollback();
            $errors['db'] = 'Ошибка при сохранении данных: ' . $e->getMessage();
        }
    }
}

// Проверка успешного сохранения через GET-параметр
if (isset($_GET['success']) && $_GET['success'] == 1) {
    $successMessage = '✅ Данные успешно сохранены!';
    $formData = []; // очищаем форму
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Анкета разработчика</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Roboto, 'Helvetica Neue', sans-serif;
            background: linear-gradient(145deg, #d9f0da 0%, #b8dfb0 100%);
            min-height: 100vh;
            padding: 40px 20px;
        }

        /* Контейнер */
        .form-container {
            max-width: 950px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 32px;
            box-shadow: 0 25px 45px -12px rgba(0, 0, 0, 0.25), 0 4px 12px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            transition: transform 0.2s ease;
        }

        /* Заголовок */
        .form-header {
            background: #1b5e20;
            padding: 28px 32px;
            text-align: center;
        }

        .form-header h1 {
            color: white;
            font-size: 1.9rem;
            font-weight: 600;
            letter-spacing: -0.3px;
            text-shadow: 0 2px 3px rgba(0,0,0,0.1);
        }

        .form-header p {
            color: #c8e6c9;
            margin-top: 8px;
            font-weight: 400;
        }

        /* Тело формы */
        .form-body {
            padding: 32px 40px;
        }

        /* Группы полей */
        .form-group {
            margin-bottom: 24px;
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            gap: 12px;
        }

        .form-group label {
            width: 180px;
            font-weight: 600;
            color: #1e3a1e;
            padding-top: 12px;
            font-size: 0.95rem;
        }

        .required-star {
            color: #c62828;
            font-size: 1.2rem;
            vertical-align: middle;
        }

        .field-wrapper {
            flex: 1;
            min-width: 200px;
        }

        input, select, textarea {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #d0e2cf;
            border-radius: 20px;
            font-size: 1rem;
            transition: all 0.2s;
            background-color: #fefef7;
            font-family: inherit;
        }

        input:focus, select:focus, textarea:focus {
            outline: none;
            border-color: #2e7d32;
            box-shadow: 0 0 0 3px rgba(46,125,50,0.2);
        }

        /* Радио группа */
        .radio-group {
            display: flex;
            gap: 28px;
            padding: 8px 0;
            flex-wrap: wrap;
        }
        .radio-group label {
            width: auto;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
        }
        input[type="radio"] {
            width: 18px;
            height: 18px;
            accent-color: #2e7d32;
        }

        /* Чекбоксы языков (сетка) */
        .languages-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 12px;
            background: #f8fff4;
            padding: 12px 16px;
            border-radius: 24px;
            border: 2px solid #d0e2cf;
        }
        .lang-check {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            font-size: 0.95rem;
        }
        .lang-check input {
            width: 18px;
            height: 18px;
            accent-color: #2e7d32;
            margin: 0;
        }

        /* Чекбокс контракта */
        .contract-check {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 20px 0 12px 0;
            background: #eef5ea;
            padding: 12px 18px;
            border-radius: 48px;
        }
        .contract-check input {
            width: 22px;
            height: 22px;
            accent-color: #2e7d32;
        }
        .contract-check label {
            font-weight: 500;
            margin: 0;
            width: auto;
        }

        /* Кнопка */
        .btn-save {
            background: #1b5e20;
            color: white;
            border: none;
            padding: 14px 28px;
            font-size: 1.2rem;
            font-weight: bold;
            border-radius: 40px;
            cursor: pointer;
            width: 100%;
            transition: 0.2s;
            margin-top: 20px;
            letter-spacing: 1px;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .btn-save:hover {
            background: #0e4a12;
            transform: scale(1.01);
            box-shadow: 0 8px 18px rgba(0,0,0,0.15);
        }

        /* Сообщения об ошибках */
        .error-msg {
            color: #c62828;
            font-size: 0.8rem;
            margin-top: 6px;
            display: block;
            font-weight: 500;
        }
        .error-list {
            background: #ffebee;
            border-left: 6px solid #c62828;
            padding: 14px 22px;
            border-radius: 28px;
            margin-bottom: 25px;
        }
        .error-list ul {
            margin-left: 20px;
            padding: 6px 0;
        }
        .success-msg {
            background: #dff0dd;
            border-left: 6px solid #2e7d32;
            padding: 14px 22px;
            border-radius: 28px;
            color: #1b5e20;
            font-weight: bold;
            margin-bottom: 25px;
        }

        /* адаптив */
        @media (max-width: 700px) {
            .form-group {
                flex-direction: column;
                gap: 6px;
            }
            .form-group label {
                width: 100%;
                padding-top: 0;
            }
            .form-body {
                padding: 24px 20px;
            }
        }
        footer {
            text-align: center;
            padding: 18px;
            background: #edf7e6;
            font-size: 0.8rem;
            color: #2c5e2a;
        }
        textarea {
            resize: vertical;
        }
    </style>
</head>
<body>
<div class="form-container">
    <div class="form-header">
        <h1>🌿 Регистрация разработчика</h1>
        <p>Заполните анкету — станьте частью IT-сообщества</p>
    </div>
    <div class="form-body">
        <?php if (!empty($errors)): ?>
            <div class="error-list">
                <strong>⚠️ Пожалуйста, исправьте следующие ошибки:</strong>
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?= htmlspecialchars($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($successMessage): ?>
            <div class="success-msg">
                <?= htmlspecialchars($successMessage) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <!-- ФИО -->
            <div class="form-group">
                <label>ФИО <span class="required-star">*</span></label>
                <div class="field-wrapper">
                    <input type="text" name="fio" value="<?= htmlspecialchars($formData['fio'] ?? '') ?>" placeholder="Иванов Иван Иванович">
                    <?php if (isset($errors['fio'])): ?>
                        <div class="error-msg"><?= htmlspecialchars($errors['fio']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Телефон -->
            <div class="form-group">
                <label>Телефон <span class="required-star">*</span></label>
                <div class="field-wrapper">
                    <input type="tel" name="phone" value="<?= htmlspecialchars($formData['phone'] ?? '') ?>" placeholder="+7 (999) 123-45-67">
                    <?php if (isset($errors['phone'])): ?>
                        <div class="error-msg"><?= htmlspecialchars($errors['phone']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- E-mail -->
            <div class="form-group">
                <label>E-mail <span class="required-star">*</span></label>
                <div class="field-wrapper">
                    <input type="email" name="email" value="<?= htmlspecialchars($formData['email'] ?? '') ?>" placeholder="ivan@example.com">
                    <?php if (isset($errors['email'])): ?>
                        <div class="error-msg"><?= htmlspecialchars($errors['email']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Дата рождения -->
            <div class="form-group">
                <label>Дата рождения <span class="required-star">*</span></label>
                <div class="field-wrapper">
                    <input type="date" name="birth_date" value="<?= htmlspecialchars($formData['birth_date'] ?? '') ?>">
                    <?php if (isset($errors['birth_date'])): ?>
                        <div class="error-msg"><?= htmlspecialchars($errors['birth_date']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Пол (радио) -->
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

            <!-- Любимые языки (чекбоксы) -->
            <div class="form-group">
                <label>Любимый ЯП <span class="required-star">*</span></label>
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
                    <textarea name="biography" rows="4" placeholder="Расскажите о себе, опыте и увлечениях..."><?= htmlspecialchars($formData['biography'] ?? '') ?></textarea>
                    <?php if (isset($errors['biography'])): ?>
                        <div class="error-msg"><?= htmlspecialchars($errors['biography']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Контракт -->
            <div class="contract-check">
                <input type="checkbox" name="contract" id="contract" <?= (isset($formData['contract']) && $formData['contract']) ? 'checked' : '' ?>>
                <label for="contract">📄 Я ознакомлен(а) с условиями контракта <span class="required-star">*</span></label>
            </div>
            <?php if (isset($errors['contract'])): ?>
                <div class="error-msg" style="margin-top:-10px; margin-bottom:15px;"><?= htmlspecialchars($errors['contract']) ?></div>
            <?php endif; ?>

            <button type="submit" class="btn-save">🌱 Сохранить анкету</button>
        </form>
    </div>
    <footer>
        © Зелёная форма — все поля защищены, данные сохраняются в MariaDB
    </footer>
</div>
</body>
</html>