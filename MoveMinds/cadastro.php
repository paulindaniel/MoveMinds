<?php
session_start();

$message = '';
$message_type = ''; // 'success' ou 'error'

// --- LIGAÇÃO À BASE DE DADOS ---
function connect_db() {
    $servidor = "localhost";
    $utilizador_bd = "root";
    $password_bd = "";
    $basedados = "moveminds";
    $ligacao = new mysqli($servidor, $utilizador_bd, $password_bd, $basedados);
    if ($ligacao->connect_error) {
        return null;
    }
    return $ligacao;
}

// Bloco para lidar com o envio do questionário
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == 'save_goal') {
    if (isset($_SESSION['new_user_id']) && !empty($_POST['foco'])) {
        $ligacao = connect_db();
        if ($ligacao) {
            $user_goal = $_POST['foco'];
            $user_id = $_SESSION['new_user_id'];
            
            $stmt = $ligacao->prepare("UPDATE users SET user_goal = ? WHERE id = ?");
            $stmt->bind_param("si", $user_goal, $user_id);
            $stmt->execute();
            $stmt->close();
            $ligacao->close();

            unset($_SESSION['new_user_id']);
            header('Location: login.php?status=registered');
            exit();
        }
    }
    header('Location: cadastro.php');
    exit();
}


// Bloco para lidar com o envio do formulário de cadastro inicial
if ($_SERVER["REQUEST_METHOD"] == "POST" && !isset($_POST['action'])) {
    
    $nickname = $_POST['nickname'] ?? '';
    $fullName = $_POST['fullName'] ?? '';
    $age = $_POST['age'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm-password'] ?? '';

    // Validações
    if (empty($nickname) || empty($fullName) || empty($email) || empty($password) || empty($age)) {
        $message = 'Por favor, preencha todos os campos.';
        $message_type = 'error';
    } elseif (!filter_var($age, FILTER_VALIDATE_INT) || $age < 13 || $age > 120) {
        $message = 'Por favor, insira uma idade válida (entre 13 e 120 anos).';
        $message_type = 'error';
    } elseif ($password !== $confirm_password) {
        $message = 'As senhas não coincidem.';
        $message_type = 'error';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Formato de e-mail inválido.';
        $message_type = 'error';
    }

    if (empty($message)) {
        $ligacao = connect_db();
        if (!$ligacao) {
            $message = 'Erro de ligação à base de dados.';
            $message_type = 'error';
        } else {
            // VERIFICAR NICKNAME DUPLICADO
            $stmt = $ligacao->prepare("SELECT id FROM users WHERE nickname = ?");
            $stmt->bind_param("s", $nickname);
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                $message = 'Este nome de utilizador já está em uso.';
                $message_type = 'error';
            }
            $stmt->close();

            // VERIFICAR E-MAIL DUPLICADO
            if(empty($message)) {
                $stmt = $ligacao->prepare("SELECT id FROM users WHERE email = ?");
                $stmt->bind_param("s", $email);
                $stmt->execute();
                if ($stmt->get_result()->num_rows > 0) {
                    $message = 'Este e-mail já está em uso.';
                    $message_type = 'error';
                }
                $stmt->close();
            }

            // SE TUDO ESTIVER OK, INSERIR
            if (empty($message)) {
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $ligacao->prepare("INSERT INTO users (nickname, fullName, email, password_hash, age) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssi", $nickname, $fullName, $email, $password_hash, $age);

                if ($stmt->execute()) {
                    $_SESSION['new_user_id'] = $stmt->insert_id;
                    $_SESSION['show_questionnaire'] = true;
                    $stmt->close();
                    $ligacao->close();
                    header("Location: cadastro.php");
                    exit();
                } else {
                    $message = 'Erro ao realizar o cadastro.';
                    $message_type = 'error';
                }
            }
            $ligacao->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Move Minds - Cadastro</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root {
            --body-bg: #f0f2f5;
            --app-bg: #ffffff;
            --text-primary: #1c1e21;
            --text-secondary: #65676b;
            --border-color: #e0e0e0;
            --btn-primary-bg: #28a745; /* Tom de verde restaurado */
            --btn-primary-text: #ffffff;
            --error-bg: #f8d7da;
            --error-color: #721c24;
            --error-border: #f5c6cb;
            --special-icon-bg: #343a40;
            --special-icon-color: #ffffff;
        }
        .dark-theme {
            --body-bg: #1e1e1e;
            --app-bg: #2c2c2c;
            --text-primary: #f0f0f0;
            --text-secondary: #b0b0b0;
            --border-color: #3f3f3f;
            --btn-primary-bg: #28a745; /* Tom de verde restaurado */
            --btn-primary-text: #ffffff;
            --error-bg: #492226;
            --error-color: #f8d7da;
            --error-border: #721c24;
            --special-icon-bg: #f0f0f0;
            --special-icon-color: #1e1e1e;
        }
        body {
            font-family: 'Inter', Arial, sans-serif;
            margin: 0;
            background-color: var(--body-bg);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            transition: background-color 0.3s ease;
        }
        .login-container {
            width: 100%;
            max-width: 400px;
            padding: 20px;
            box-sizing: border-box;
        }
        .login-card {
            background-color: var(--app-bg);
            color: var(--text-primary);
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            border: 1px solid var(--border-color);
        }
        .card-header { text-align: center; margin-bottom: 25px; }
        .card-header .logo { width: 60px; height: 60px; margin-bottom: 10px; }
        .card-header h2 { margin: 0; font-size: 24px; font-weight: 600; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-size: 14px; font-weight: 500; color: var(--text-secondary); }
        .form-group input { width: 100%; padding: 12px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--body-bg); color: var(--text-primary); font-size: 16px; box-sizing: border-box; transition: border-color .2s; }
        .form-group input:focus { outline: none; border-color: var(--btn-primary-bg); box-shadow: 0 0 0 3px color-mix(in srgb, var(--btn-primary-bg) 20%, transparent); }
        .register-btn { width: 100%; padding: 12px; border-radius: 8px; border: none; font-size: 16px; font-weight: 600; cursor: pointer; background-color: var(--btn-primary-bg); color: white; transition: opacity .2s; }
        .register-btn:hover { opacity: 0.9; }
        .footer-link { text-align: center; margin-top: 20px; font-size: 14px; }
        .footer-link a { color: var(--btn-primary-bg); text-decoration: none; font-weight: 600; }
        .message-box { padding: 10px; border-radius: 8px; text-align: center; margin-bottom: 20px; font-size: 14px; }
        .message-box.error { background-color: var(--error-bg); color: var(--error-color); border: 1px solid var(--error-border); }

        .theme-toggle-fab { 
            position: fixed; 
            bottom: 25px; 
            right: 25px; 
            width: 50px; 
            height: 50px; 
            background-color: var(--special-icon-bg); 
            color: var(--special-icon-color); 
            border-radius: 50%; 
            display: grid; 
            place-items: center; 
            font-size: 22px; 
            cursor: pointer; 
            z-index: 1001; 
            box-shadow: 0 4px 12px rgba(0,0,0,0.15); 
            transition: background-color 0.3s ease, color 0.3s ease, transform 0.2s ease; 
        }
        .theme-toggle-fab:hover { 
            transform: scale(1.1); 
        }

        /* --- Estilos do Modal (Pop-up) Moderno --- */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(5px);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 1000;
            opacity: 0;
            animation: fadeIn 0.3s forwards;
        }
        @keyframes fadeIn {
            to { opacity: 1; }
        }
        .modal-content {
            background-color: var(--app-bg);
            color: var(--text-primary);
            padding: 30px;
            border-radius: 15px;
            width: 90%;
            max-width: 500px;
            text-align: center;
            border: 1px solid var(--border-color);
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            transform: scale(0.95);
            animation: scaleUp 0.3s forwards ease-out;
        }
        @keyframes scaleUp {
            to { transform: scale(1); }
        }
        .modal-header { font-size: 1.8em; font-weight: bold; margin-bottom: 10px; color: var(--text-primary); }
        .modal-subheader { font-size: 1em; color: var(--text-secondary); margin-bottom: 30px; }
        
        .foco-option { 
            display: flex;
            align-items: center;
            gap: 15px;
            width: 100%; 
            padding: 15px; 
            margin-bottom: 12px; 
            border-radius: 10px; 
            border: 1px solid var(--border-color); 
            background-color: transparent; 
            color: var(--text-primary);
            cursor: pointer; 
            transition: all 0.2s ease-in-out; 
            text-align: left; 
            box-sizing: border-box; 
        }
        .foco-option:hover { 
            border-color: var(--btn-primary-bg);
            background-color: color-mix(in srgb, var(--btn-primary-bg) 10%, transparent);
        }
        .foco-option input { display: none; }
        .foco-option.selected { 
            border-color: var(--btn-primary-bg); 
            background-color: color-mix(in srgb, var(--btn-primary-bg) 20%, transparent);
            box-shadow: 0 0 10px color-mix(in srgb, var(--btn-primary-bg) 30%, transparent);
        }
        .foco-icon {
            font-size: 1.5em;
            color: var(--btn-primary-bg);
            width: 30px;
            text-align: center;
        }
        .foco-text-content { flex: 1; }
        .foco-title { font-size: 1.1em; font-weight: bold; margin-bottom: 5px; }
        .foco-desc { font-size: 0.9em; color: var(--text-secondary); }
        .modal-button { 
            width: 100%; 
            background-color: var(--btn-primary-bg); 
            padding: 15px; 
            border: none; 
            border-radius: 10px; 
            color: var(--btn-primary-text); 
            font-size: 1.1em; 
            font-weight: bold; 
            cursor: pointer; 
            margin-top: 15px;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .modal-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px color-mix(in srgb, var(--btn-primary-bg) 40%, transparent);
        }

    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="card-header">
                <img src="logo.png" alt="Logo Move Minds" class="logo">
                <h2>Crie a sua conta</h2>
            </div>

            <?php if (!empty($message)): ?>
                <div class="message-box <?php echo $message_type; ?>">
                    <?php echo $message; ?>
                </div>
            <?php endif; ?>

            <form id="register-form" method="POST" action="cadastro.php">
                <div class="form-group">
                    <label for="nickname">Nome de Utilizador</label>
                    <input type="text" id="nickname" name="nickname" required>
                </div>
                <div class="form-group">
                    <label for="fullName">Nome Completo</label>
                    <input type="text" id="fullName" name="fullName" required>
                </div>
                <div class="form-group">
                    <label for="age">Sua Idade</label>
                    <input type="number" id="age" name="age" required min="13" max="120">
                </div>
                <div class="form-group">
                    <label for="email">E-mail</label>
                    <input type="email" id="email" name="email" required>
                </div>
                <div class="form-group">
                    <label for="password">Senha</label>
                    <input type="password" id="password" name="password" required>
                </div>
                <div class="form-group">
                    <label for="confirm-password">Confirmar Senha</label>
                    <input type="password" id="confirm-password" name="confirm-password" required>
                </div>
                <button type="submit" class="register-btn">Continuar</button>
            </form>
            <div class="footer-link">
                <p>Já tem uma conta? <a href="login.php">Entre</a></p>
            </div>
        </div>
    </div>
    
    <div class="theme-toggle-fab" id="theme-toggle">
        <i class="fas fa-moon"></i>
    </div>
    
    <?php
    if (isset($_SESSION['show_questionnaire']) && $_SESSION['show_questionnaire']):
        unset($_SESSION['show_questionnaire']);
    ?>
    <div class="modal-overlay">
        <div class="modal-content">
            <h1 class="modal-header">Qual é o seu ritmo?</h1>
            <p class="modal-subheader">Selecione seu objetivo principal para personalizarmos sua jornada.</p>

            <form method="POST" action="cadastro.php" id="goal-form">
                <input type="hidden" name="action" value="save_goal">
                <label class="foco-option">
                    <input type="radio" name="foco" value="Performance" required>
                    <i class="fas fa-bolt foco-icon"></i>
                    <div class="foco-text-content">
                        <div class="foco-title">Performance</div>
                        <div class="foco-desc">Superar limites com treinos de alta intensidade.</div>
                    </div>
                </label>
                <label class="foco-option">
                    <input type="radio" name="foco" value="Consistência">
                    <i class="fas fa-calendar-check foco-icon"></i>
                    <div class="foco-text-content">
                        <div class="foco-title">Consistência</div>
                        <div class="foco-desc">Criar o hábito de se exercitar regularmente.</div>
                    </div>
                </label>
                <label class="foco-option">
                    <input type="radio" name="foco" value="Bem-Estar">
                    <i class="fas fa-heart-pulse foco-icon"></i>
                    <div class="foco-text-content">
                        <div class="foco-title">Bem-Estar</div>
                        <div class="foco-desc">Mais saúde e longevidade, com foco em mobilidade.</div>
                    </div>
                </label>
                <button type="submit" class="modal-button">COMEÇAR MINHA JORNADA</button>
            </form>
        </div>
    </div>
    <script>
        document.querySelectorAll('.foco-option').forEach(option => {
            option.addEventListener('click', () => {
                document.querySelectorAll('.foco-option').forEach(opt => opt.classList.remove('selected'));
                option.classList.add('selected');
                option.querySelector('input[type="radio"]').checked = true;
            });
        });
    </script>
    <?php endif; ?>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const themeToggle = document.getElementById('theme-toggle');
            if(!themeToggle) return;
            const body = document.body;
            const themeIcon = themeToggle.querySelector('i');
            
            const applyTheme = (theme) => {
                if (theme === 'dark') {
                    body.classList.add('dark-theme');
                    themeIcon.classList.remove('fa-moon');
                    themeIcon.classList.add('fa-sun');
                } else {
                    body.classList.remove('dark-theme');
                    themeIcon.classList.remove('fa-sun');
                    themeIcon.classList.add('fa-moon');
                }
            };
            
            const savedTheme = localStorage.getItem('theme') || 'light';
            applyTheme(savedTheme);

            themeToggle.addEventListener('click', () => {
                const isDark = body.classList.contains('dark-theme');
                if (isDark) {
                    applyTheme('light');
                    localStorage.setItem('theme', 'light');
                } else {
                    applyTheme('dark');
                    localStorage.setItem('theme', 'dark');
                }
            });
        });
    </script>
</body>
</html>

