<?php
// Inicia a sessão para controle de usuário
session_start();

// Define um ID de usuário fixo para fins de teste. Substitua pela sua lógica de autenticação.
if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1;
}
$userId = $_SESSION['user_id'];

// --- Configurações e Conexão com o Banco de Dados ---
$host = 'localhost';
$db   = 'moveminds';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';
$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    // Se a conexão falhar, interrompe e envia uma resposta de erro
    header('Content-Type: application/json');
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Falha na conexão com o banco de dados.']);
    exit;
}

// --- Função para Calcular XP ---
function calculateXP($challenge) {
    $type = $challenge['type'];
    $target = $challenge['target'];
    $xp = 0;
    if (in_array($type, ['run', 'cycle', 'walk'])) {
        if ($target >= 20) $xp = 1000;
        elseif ($target >= 15) $xp = 600;
        elseif ($target >= 10) $xp = 400;
        elseif ($target >= 5) $xp = 100;
        else $xp = 50;
    } elseif ($type === 'gym') {
        if ($target >= 200) $xp = 500;
        elseif ($target >= 100) $xp = 300;
        elseif ($target >= 50) $xp = 150;
        else $xp = 50;
    }
    return $xp;
}


// --- Roteador de Ações (Lógica da API) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Determina a ação a ser executada
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $_POST['action'] ?? $input['action'] ?? null;
    
    // Define a resposta padrão como JSON
    header('Content-Type: application/json');
    $response = ['success' => false];

    switch ($action) {
        case 'add_challenge':
            $name = trim($_POST['challengeName'] ?? '');
            $type = trim($_POST['activityType'] ?? '');
            $target = filter_input(INPUT_POST, 'targetValue', FILTER_VALIDATE_FLOAT);

            if (empty($name) || empty($type) || $target === false || $target <= 0) {
                $response['message'] = 'Por favor, preencha todos os campos corretamente.';
            } else {
                try {
                    $stmt = $pdo->prepare("INSERT INTO challenges (user_id, name, type, target) VALUES (?, ?, ?, ?)");
                    if ($stmt->execute([$userId, $name, $type, $target])) {
                        $response['success'] = true;
                        $response['challenge'] = [
                            'id' => $pdo->lastInsertId(),
                            'name' => $name, 'type' => $type, 'target' => $target,
                            'current' => 0, 'status' => 'in-progress'
                        ];
                    }
                } catch (PDOException $e) { $response['message'] = 'Erro no banco de dados.'; }
            }
            break;

        case 'update_challenge_progress':
            $id = $input['id'] ?? null;
            $current = $input['current'] ?? null;
            if (is_numeric($id) && is_numeric($current)) {
                $stmt = $pdo->prepare("UPDATE challenges SET current = ? WHERE id = ? AND user_id = ?");
                if ($stmt->execute([$current, $id, $userId])) $response['success'] = true;
            }
            break;

        case 'delete_challenge':
            $id = $input['id'] ?? null;
            if (is_numeric($id)) {
                $stmt = $pdo->prepare("DELETE FROM challenges WHERE id = ? AND user_id = ?");
                if ($stmt->execute([$id, $userId])) $response['success'] = true;
            }
            break;

        case 'complete_challenge':
            $id = $input['id'] ?? null;
            if (is_numeric($id)) {
                try {
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare("SELECT * FROM challenges WHERE id = ? AND user_id = ? AND status != 'completed'");
                    $stmt->execute([$id, $userId]);
                    $challenge = $stmt->fetch();

                    if ($challenge) {
                        $xpGained = calculateXP($challenge);
                        $pdo->prepare("UPDATE challenges SET status = 'completed', current = target WHERE id = ?")->execute([$id]);
                        $pdo->prepare("UPDATE users SET xp = xp + ? WHERE id = ?")->execute([$xpGained, $userId]);
                        $pdo->commit();
                        $response = ['success' => true, 'xpGained' => $xpGained];
                    } else {
                        $pdo->rollBack();
                        $response['message'] = 'Desafio já completo ou não encontrado.';
                    }
                } catch (PDOException $e) {
                    $pdo->rollBack();
                    $response['message'] = 'Erro no banco de dados ao completar desafio.';
                }
            }
            break;
    }
    
    // Envia a resposta JSON e encerra o script para não carregar o HTML
    echo json_encode($response);
    exit;
}


// --- Lógica para Carregamento Inicial da Página ---
try {
    $stmt = $pdo->prepare("SELECT id, name, type, target, current, status FROM challenges WHERE user_id = ? ORDER BY id DESC");
    $stmt->execute([$userId]);
    $challenges = $stmt->fetchAll();

    $stmt_xp = $pdo->prepare("SELECT xp FROM users WHERE id = ?");
    $stmt_xp->execute([$userId]);
    $user_xp = $stmt_xp->fetchColumn();
} catch (PDOException $e) {
    die("Erro ao carregar dados iniciais: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Move Minds - Início</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <style>
        /* Estilos Globais e Variáveis de Tema (CSS idêntico ao anterior) */
        :root {
            /* Tema Claro (Padrão) */
            --body-bg: #f0f2f5;
            --app-bg: #ffffff;
            --text-primary: #1c1e21;
            --text-secondary: #65676b;
            --border-color: #e0e0e0;
            --header-icon-color: #606770;
            --search-bg: #f0f2f5;
            --card-bg: #ffffff;
            --card-border: #e0e0e0;
            --btn-dark-bg: #343a40;
            --btn-primary-bg: #000000;
            --footer-bg: #ffffff;
            --footer-icon-inactive: #65676b;
            --footer-icon-active: #000000;
            --check-icon-color: #28a745;
            --special-icon-bg: #343a40;
            --special-icon-color: #ffffff;
            --special-icon-active-bg: #000000;
            --overlay-bg: rgba(0, 0, 0, 0.5);
            --notification-bg: #28a745;
            --activity-run-color: #ff4c4c;
            --activity-cycle-color: #4c8cff;
            --activity-walk-color: #28a745;
            --activity-gym-color: #f2994a;
            --btn-pause-bg: #ffc107;
            --trophy-color: #FFD700;
            --menu-bg: #ffffff;
        }

        .dark-theme {
            /* Tema Escuro */
            --body-bg: #121212;
            --app-bg: #1e1e1e;
            --text-primary: #f0f0f0;
            --text-secondary: #b0b0b0;
            --border-color: #3f3f3f;
            --header-icon-color: #f0f0f0;
            --search-bg: #3f3f3f;
            --card-bg: #2c2c2c;
            --menu-bg: #2c2c2c;
            --btn-primary-bg: #1e1e1e;
            --footer-bg: #1e1e1e;
            --footer-icon-inactive: #888;
            --footer-icon-active: #ffffff;
            --check-icon-color: #4CAF50;
            --special-icon-bg: #f0f0f0;
            --special-icon-color: #1e1e1e;
            --special-icon-active-bg: #ffffff;
        }

        body {
            font-family: 'Inter', Arial, sans-serif;
            margin: 0;
            background-color: var(--body-bg);
            color: var(--text-primary);
            display: flex;
            justify-content: center;
            min-height: 100vh;
            transition: background-color 0.3s ease, color 0.3s ease;
        }

        .main-container {
            width: 100%;
            max-width: 1200px;
            background-color: var(--app-bg);
            box-shadow: 0 0 20px rgba(0,0,0,0.1);
            display: flex;
            flex-direction: column;
            position: relative;
            padding-bottom: 75px;
            transition: background-color 0.3s ease, color 0.3s ease;
            overflow-x: hidden;
        }

        /* Header */
        .header { display: flex; align-items: center; justify-content: space-between; padding: 15px 20px; background-color: var(--app-bg); border-bottom: 1px solid var(--border-color); position: sticky; top: 0; z-index: 100; transition: background-color 0.3s ease, border-color 0.3s ease; }
        .header .menu-toggle { font-size: 22px; color: var(--header-icon-color); cursor: pointer; }
        .header .logo { width: 35px; height: 35px; border-radius: 50%; object-fit: cover; }
        .header .search-bar { flex-grow: 1; max-width: 450px; display: flex; align-items: center; background-color: var(--search-bg); border-radius: 20px; padding: 8px 12px; margin: 0 15px; transition: background-color 0.3s ease; }
        .search-bar i { color: var(--text-secondary); margin-right: 8px; font-size: 0.9em; }
        .search-bar input { flex-grow: 1; background: none; border: none; color: var(--text-primary); font-size: 14px; outline: none; }
        .search-bar input::placeholder { color: var(--text-secondary); }

        /* Menu Lateral */
        .side-menu { position: fixed; top: 0; left: 0; width: 280px; height: 100%; background-color: var(--menu-bg); z-index: 1002; transform: translateX(-100%); transition: transform 0.3s ease-in-out; display: flex; flex-direction: column; padding: 20px; box-shadow: 4px 0px 15px rgba(0,0,0,0.1); }
        .side-menu.open { transform: translateX(0); }
        .menu-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
        .menu-header .logo-menu { font-weight: bold; font-size: 20px; color: var(--text-primary); }
        .close-menu-btn { font-size: 28px; cursor: pointer; color: var(--text-secondary); }
        .side-menu nav ul { list-style: none; padding: 0; margin: 0; }
        .side-menu nav a { display: block; padding: 15px 10px; color: var(--text-primary); text-decoration: none; font-size: 18px; border-radius: 8px; transition: background-color 0.2s ease; position: relative;}
        .side-menu nav a:hover { background-color: var(--search-bg); }
        .side-menu nav a i { margin-right: 15px; width: 24px; text-align: center; color: var(--text-secondary); }
        
        /* Overlay */
        .overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background-color: var(--overlay-bg); z-index: 1001; opacity: 0; visibility: hidden; transition: opacity 0.3s ease, visibility 0.3s ease; }
        .overlay.visible { opacity: 1; visibility: visible; }
        
        /* Botão de Tema Flutuante */
        .theme-toggle-fab { position: fixed; bottom: 95px; right: 25px; width: 50px; height: 50px; background-color: var(--special-icon-bg); color: var(--special-icon-color); border-radius: 50%; display: grid; place-items: center; font-size: 22px; cursor: pointer; z-index: 999; box-shadow: 0 4px 12px rgba(0,0,0,0.15); transition: background-color 0.3s ease, color 0.3s ease, transform 0.2s ease; }
        .theme-toggle-fab:hover { transform: scale(1.1); }

        /* Banner */
        .banner { padding: 0; margin: 0; }
        .banner img { width: 100%; display: block; max-height: 180px; object-fit: cover; }

        /* Seção Desafios */
        .challenges { padding: 0 15px; margin-top: 25px; }
        .challenges-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; }
        .challenges-header h2 { font-size: 16px; color: var(--text-secondary); font-weight: 600; text-transform: uppercase; letter-spacing: 1.5px; margin: 0; }
        .challenges-header h2 i { margin-left: 8px; }
        .add-challenge-btn { background: var(--btn-primary-bg); color: white; border: none; width: 35px; height: 35px; border-radius: 50%; font-size: 16px; cursor: pointer; display: grid; place-items: center; transition: background-color .2s ease; }
        .add-challenge-btn:hover { opacity: 0.9; }

        .challenge-filters { display: flex; gap: 8px; margin-bottom: 20px; }
        .filter-btn { background-color: var(--search-bg); border: 1px solid var(--border-color); color: var(--text-secondary); padding: 8px 16px; border-radius: 20px; cursor: pointer; font-size: 14px; font-weight: 500; transition: all 0.2s ease; }
        .filter-btn.active { background-color: var(--btn-primary-bg); color: white; border-color: var(--btn-primary-bg); }
        .dark-theme .filter-btn.active { color: #1e1e1e; background-color: #f0f0f0; border-color: #f0f0f0; }

        /* Card de Atividade */
        .challenges-list .challenge-item { background: var(--card-bg); padding: 20px; border-radius: 15px; margin-bottom: 15px; border: 1px solid var(--border-color); box-shadow: 0 4px 12px rgba(0,0,0,0.05); transition: opacity 0.3s; }
        .challenge-item.completed { opacity: 0.7; }
        .challenge-info { display: flex; align-items: center; justify-content: space-between; margin-bottom: 15px; }
        .challenge-title { display: flex; align-items: center; gap: 15px; }
        .challenge-title i { font-size: 28px; width: 30px; text-align: center; }
        .challenge-title .fa-person-running { color: var(--activity-run-color); }
        .challenge-title .fa-bicycle { color: var(--activity-cycle-color); }
        .challenge-title .fa-person-walking { color: var(--activity-walk-color); }
        .challenge-title .fa-dumbbell { color: var(--activity-gym-color); }
        .challenge-title .fa-trophy { color: var(--trophy-color); }
        .challenge-title span { font-weight: 600; font-size: 16px; }
        .challenge-actions button { background: none; border: none; color: var(--text-secondary); cursor: pointer; font-size: 16px; margin-left: 10px; }
        
        .progress-details { font-size: 14px; color: var(--text-secondary); margin-bottom: 8px; }
        .progress-details strong { color: var(--text-primary); }
        .progress-bar-container { width: 100%; background: var(--search-bg); border-radius: 10px; height: 12px; overflow: hidden; }
        .progress-bar { height: 100%; width: 0; border-radius: 10px; transition: width .3s ease; }
        .challenge-item[data-type="run"] .progress-bar { background-color: var(--activity-run-color); }
        .challenge-item[data-type="cycle"] .progress-bar { background-color: var(--activity-cycle-color); }
        .challenge-item[data-type="walk"] .progress-bar { background-color: var(--activity-walk-color); }
        .challenge-item[data-type="gym"] .progress-bar { background-color: var(--activity-gym-color); }
        .challenge-item.completed .progress-bar { background-color: var(--check-icon-color); }


        .challenge-footer { margin-top: 15px; text-align: right; }
        .start-activity-btn { background-color: var(--btn-primary-bg); color: white; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 600; cursor: pointer; transition: opacity 0.2s; }
        .start-activity-btn:hover { opacity: 0.9; }

        .gym-counter { display: flex; justify-content: center; align-items: center; gap: 15px; }
        .gym-counter span { font-size: 18px; font-weight: 600; min-width: 60px; text-align: center; }
        .counter-btn { background: var(--search-bg); border: 1px solid var(--border-color); color: var(--text-primary); width: 35px; height: 35px; border-radius: 50%; cursor: pointer; font-size: 18px; }

        /* Seção "For You" e Carrossel */
        .for-you { text-align: center; font-size: 16px; color: var(--text-secondary); margin: 25px 0 15px 0; font-weight: 600; text-transform: uppercase; letter-spacing: 1.5px; }
        .carousel { position: relative; padding: 0 15px; }
        .carousel-wrapper { overflow: hidden; border-radius: 12px; }
        .carousel-images { display: flex; transition: transform .5s ease-in-out; }
        .carousel-image-wrapper { min-width: 100%; position: relative; cursor: pointer; }
        .carousel-img { width: 100%; display: block; aspect-ratio: 2 / 1; object-fit: cover; }
        .image-caption { position: absolute; bottom: 0; left: 0; right: 0; background: rgba(0,0,0,0.6); color: white; padding: 10px; text-align: center; font-size: 14px; font-weight: 600; }
        .carousel .prev, .carousel .next { position: absolute; top: 50%; transform: translateY(-50%); background: rgba(0,0,0,0.4); color: white; border: none; border-radius: 50%; width: 35px; height: 35px; cursor: pointer; z-index: 10; font-size: 16px; display: grid; place-items: center;}
        .carousel .prev { left: 25px; }
        .carousel .next { right: 25px; }
        
        /* Modal */
        .modal { position: fixed; z-index: 1003; left: 0; top: 0; width: 100%; height: 100%; background: var(--overlay-bg); display: none; justify-content: center; align-items: center; }
        .modal.open { display: flex; }
        .modal-content { background: var(--app-bg); padding: 25px; border-radius: 15px; box-shadow: 0 5px 20px rgba(0,0,0,0.2); width: 90%; max-width: 400px; position: relative; }
        .modal-content .close-btn { float: right; font-size: 28px; cursor: pointer; color: var(--text-secondary); }
        .modal-content h3 { margin-top: 0; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-size: 14px; font-weight: 600; color: var(--text-secondary); }
        .form-group input { width: 100%; padding: 12px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--search-bg); color: var(--text-primary); font-size: 16px; box-sizing: border-box; }
        
        .activity-type-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 5px; }
        .type-option { padding: 15px; border: 2px solid var(--border-color); border-radius: 8px; text-align: center; cursor: pointer; transition: all 0.2s ease; display: flex; flex-direction: column; align-items: center; gap: 8px; font-size: 14px; color: var(--text-secondary); }
        .type-option i { font-size: 24px; }
        .type-option.active { border-color: var(--btn-primary-bg); background-color: var(--search-bg); color: var(--text-primary); font-weight: 600; }
        .dark-theme .type-option.active { border-color: var(--check-icon-color); }
        .save-btn { width: 100%; padding: 12px; background: var(--btn-primary-bg); color: white; border: none; border-radius: 8px; font-size: 16px; cursor: pointer; margin-top: 10px; }

        /* Activity Tracking Modal */
        #activityModal .modal-content { text-align: center; }
        .activity-display { position: relative; }
        #activityModal h3 { font-size: 24px; margin-bottom: 10px; }
        #activityModal .activity-icon i { font-size: 48px; margin-bottom: 20px; }
        .activity-stats { display: flex; justify-content: space-around; margin: 25px 0; }
        .stat-item { flex: 1; }
        .stat-item .value { font-size: 36px; font-weight: bold; }
        .stat-item .label { font-size: 14px; color: var(--text-secondary); }
        .activity-modal-buttons { display: flex; gap: 10px; margin-top: 20px; }
        .activity-modal-buttons button { flex: 1; width: 100%; padding: 15px; color: white; border: none; border-radius: 8px; font-size: 16px; font-weight: 600; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; }
        .stop-activity-btn { background-color: var(--activity-run-color); }
        .pause-resume-btn { background-color: var(--btn-pause-bg); color: #1c1e21 !important; }

        /* Leaflet Customizations */
        .leaflet-dumbbell-icon {
            background-color: var(--app-bg);
            border: 2px solid var(--btn-primary-bg);
            border-radius: 50%;
            width: 32px;
            height: 32px;
            display: flex;
            justify-content: center;
            align-items: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
        }
        .leaflet-dumbbell-icon i {
            color: var(--btn-primary-bg);
            font-size: 16px;
        }
        .dark-theme .leaflet-dumbbell-icon {
            background-color: var(--special-icon-bg);
            border-color: var(--special-icon-bg);
        }
        .dark-theme .leaflet-dumbbell-icon i {
            color: var(--special-icon-color);
        }
        .leaflet-popup-content-wrapper {
            background-color: var(--app-bg);
            color: var(--text-primary);
            border-radius: 12px;
        }
        .leaflet-popup-content {
            margin: 15px;
        }
        .leaflet-popup-content b {
            font-size: 16px;
            display: block;
            margin-bottom: 10px;
            text-align: center;
        }
        .leaflet-popup-actions {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-top: 10px;
        }
        .leaflet-popup-button {
            background-color: var(--search-bg);
            color: var(--text-primary);
            border: 1px solid var(--border-color);
            padding: 8px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 14px;
            text-align: center;
            transition: background-color 0.2s;
        }
        .leaflet-popup-button:hover {
            background-color: var(--border-color);
        }
        
        /* Footer */
        .footer-nav { position: fixed; bottom: 0; left: 50%; transform: translateX(-50%); width: 100%; max-width: 1200px; display: flex; justify-content: space-around; align-items: flex-end; background-color: var(--footer-bg); padding: 8px 0; border-top: 1px solid var(--border-color); z-index: 998; transition: background-color 0.3s ease, border-color 0.3s ease; }
        .nav-item { display: flex; flex-direction: column; align-items: center; text-decoration: none; color: var(--footer-icon-inactive); font-size: 10px; padding: 5px; flex: 1; text-align: center; transition: color 0.3s ease; }
        .nav-item i { font-size: 20px; margin-bottom: 4px; }
        .nav-item.active { color: var(--footer-icon-active); }
        .nav-item.special-item { position: relative; }
        .nav-item.special-item .icon-wrapper { background-color: var(--special-icon-bg); border-radius: 50%; width: 50px; height: 50px; display: flex; justify-content: center; align-items: center; margin-bottom: 2px; margin-top: -25px; border: 4px solid var(--footer-bg); box-shadow: 0 -3px 6px rgba(0,0,0,0.1); transition: background-color 0.3s ease, border-color 0.3s ease; position: relative; }
        .nav-item.special-item .icon-wrapper i { font-size: 24px; color: var(--special-icon-color); }
        .nav-item.special-item.active .icon-wrapper { background-color: var(--special-icon-active-bg); }
        
        /* Notificação */
        .notification {
            position: fixed;
            bottom: 95px;
            left: 50%;
            transform: translate(-50%, 200px);
            background-color: var(--card-bg);
            color: var(--text-primary);
            padding: 16px;
            border-radius: 12px;
            z-index: 2000;
            opacity: 0;
            visibility: hidden;
            transition: all 0.4s cubic-bezier(0.68, -0.55, 0.27, 1.55);
            box-shadow: 0 8px 24px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 280px;
            border-left: 6px solid var(--notification-bg);
        }
        .notification i {
            font-size: 22px;
            color: var(--notification-bg);
        }
        .notification.show {
            opacity: 1;
            visibility: visible;
            transform: translate(-50%, 0);
        }
        .notification.error {
            border-left-color: var(--activity-run-color);
        }
        .notification.error i {
            color: var(--activity-run-color);
        }

        @media (min-width: 768px) { .banner img { max-height: 400px; } .challenges { padding: 0 40px; } .carousel-img { aspect-ratio: 16/9; } }
    </style>
</head>
<body>
    <!-- Menu Lateral e Overlay -->
    <div id="side-menu" class="side-menu">
        <div class="menu-header"> <span class="logo-menu">Move Minds</span> <span id="close-menu-btn" class="close-menu-btn">&times;</span> </div>
        <nav>
            <ul>
                <li><a href="home.php"><i class="fas fa-home"></i>Início</a></li>
                <li><a href="shop.html"><i class="fas fa-rocket"></i>Planos</a></li>
                <li><a href="shop.html"><i class="fas fa-shopping-bag"></i>Produtos</a></li>
                <li><a href="progresso.php"><i class="fas fa-chart-line"></i>Progresso</a></li>
                <li><a href="carrinho.php"><i class="fas fa-shopping-cart"></i>Carrinho</a></li>
                <li><a href="perfil.php"><i class="fas fa-user-circle"></i>Perfil</a></li>
                <li><a href="config.php"><i class="fas fa-cog"></i>Configurações</a></li>
            </ul>
        </nav>
    </div>
    <div id="overlay" class="overlay"></div>

    <div class="main-container" id="main-container">
        <header class="header">
            <i class="fas fa-bars menu-toggle" id="menu-toggle"></i>
            <div class="search-bar"><i class="fas fa-search"></i><input type="text" placeholder="Buscar"></div>
            <img src="./assets/logo.png" alt="Logo MN" class="logo">
        </header>
        
        <div class="theme-toggle-fab" id="theme-toggle"><i class="fas fa-moon"></i></div>
        <section class="banner"><img src="./assets/banner.png" alt="Banner Principal"></section>
        
        <section class="challenges">
            <div class="challenges-header">
                <h2>SUAS ATIVIDADES <i class="fas fa-bullseye"></i></h2>
                <button class="add-challenge-btn" aria-label="Adicionar desafio"><i class="fas fa-plus"></i></button>
            </div>
             <div class="challenge-filters">
                <button class="filter-btn active" data-filter="all">Todos</button>
                <button class="filter-btn" data-filter="in-progress">Em Andamento</button>
                <button class="filter-btn" data-filter="completed">Concluídos</button>
            </div>
            <div class="challenges-list" id="challengesList"></div>
        </section>

        <div class="for-you">PARA VOCÊ</div>
        
        <section class="carousel" aria-label="Carrossel de academias">
            <button aria-label="Anterior" class="prev"> <i class="fas fa-chevron-left"></i> </button>
            <div class="carousel-wrapper">
                <div class="carousel-images">
                    <div class="carousel-image-wrapper" data-lat="-22.7340" data-lon="-45.1230" data-name="Guaráfit Lorena">
                        <img src="https://images.totalpass.com/public/1280x720/czM6Ly90cC1pbWFnZS1hZG1pbi1wcm9kL2d5bXMvOXp5cHg4aGRyNHRzMW41ZWp5amMxYnN2YnA3YW9ueWtmd21jN2lyZjl5Z3JpMGFnOTdvMnB4b205eG42" alt="Academia Guarafit" class="carousel-img" />
                        <div class="image-caption">Guaráfit a 2 km de você!</div>
                    </div>
                    <div class="carousel-image-wrapper" data-lat="-22.7425" data-lon="-45.1060" data-name="Panobianco Lorena">
                        <img src="https://scontent.fsjk2-1.fna.fbcdn.net/v/t1.6435-9/125489631_794921461364479_1546210280734340654_n.jpg?_nc_cat=105&ccb=1-7&_nc_sid=127cfc&_nc_ohc=PgD1Ypt5dBYQ7kNvwEe3gJy&_nc_oc=AdliTPVDX4QAAW4Z7cVcHqaXEr7s5f867IgN-20AAtLhlaJ87wIvOak7ymEUjVnQeBs&_nc_zt=23&_nc_ht=scontent.fsjk2-1.fna&_nc_gid=YnWxUPToKel05AZU5QYu5w&oh=00_AfYb-I3wm9DjEtGFIU0Nu17fTSr_oes2lUNHYsOa-MV6lw&oe=68F8C63B" alt="Academia Panobianco" class="carousel-img" />
                        <div class="image-caption">Panobianco a 3 km de você!</div>
                    </div>
                    <div class="carousel-image-wrapper" data-lat="-22.8085" data-lon="-45.1889" data-name="Smart Fit Guaratinguetá">
                        <img src="https://lh3.googleusercontent.com/p/AF1QipOXdCKkjlpx2uoNYTry2Jn31FizR_Ce9IagEwf1=s1360-w1360-h1020-rw" alt="Academia Smart Fit" class="carousel-img" />
                        <div class="image-caption">SmartFit a 1 km de você!</div>
                    </div>
                </div>
            </div>
            <button aria-label="Próximo" class="next"> <i class="fas fa-chevron-right"></i> </button>
        </section>
        
        <footer class="footer-nav"> 
            <a href="home.php" class="nav-item special-item active"><div class="icon-wrapper"><i class="fas fa-home"></i></div><span>Início</span></a> 
            <a href="progresso.php" class="nav-item"><i class="fas fa-chart-line"></i><span>Progresso</span></a> 
            <a href="shop.html" class="nav-item"><i class="fas fa-shopping-bag"></i><span>Loja</span></a> 
            <a href="config.php" class="nav-item"><i class="fas fa-cog"></i><span>Config.</span></a> 
            <a href="perfil.php" class="nav-item"><i class="fas fa-user-circle"></i><span>Perfil</span></a> 
        </footer>
    </div>
    
    <div id="notification" class="notification"></div>
    
    <!-- Modal de Criação/Edição de Desafio -->
    <div class="modal" id="challengeModal">
        <div class="modal-content">
            <span class="close-btn">&times;</span>
            <h3 id="modalTitle">Nova Atividade</h3>
            <form id="challengeForm">
                <input type="hidden" name="action" value="add_challenge">
                <div class="form-group">
                    <label>Escolha a Atividade</label>
                    <div class="activity-type-grid">
                        <div class="type-option active" data-type="run"><i class="fas fa-person-running"></i><span>Corrida</span></div>
                        <div class="type-option" data-type="cycle"><i class="fas fa-bicycle"></i><span>Ciclismo</span></div>
                        <div class="type-option" data-type="walk"><i class="fas fa-person-walking"></i><span>Caminhada</span></div>
                        <div class="type-option" data-type="gym"><i class="fas fa-dumbbell"></i><span>Treino</span></div>
                    </div>
                    <input type="hidden" id="activityType" name="activityType" value="run">
                </div>
                <div class="form-group">
                    <label for="challengeName">Nome da Meta</label>
                    <input type="text" id="challengeName" name="challengeName" placeholder="Ex: Correr 5km" required>
                </div>
                <div class="form-group">
                    <label id="targetLabel" for="targetValue">Distância (km)</label>
                    <input type="number" id="targetValue" name="targetValue" placeholder="Ex: 5" required step="0.1">
                </div>
                <button type="submit" class="save-btn">Salvar Meta</button>
            </form>
        </div>
    </div>

    <!-- Modal de Rastreamento de Atividade -->
    <div class="modal" id="activityModal">
        <div class="modal-content">
            <div class="activity-display">
                <div id="pausedOverlay" class="paused-overlay">
                    <i class="fas fa-play"></i>
                    <span>Pausado</span>
                </div>
                <h3 id="activityTitle">Iniciando...</h3>
                <div class="activity-icon" id="activityIcon"></div>
                <div class="activity-stats">
                    <div class="stat-item">
                        <div id="activityTimer" class="value">00:00:00</div>
                        <div class="label">DURAÇÃO</div>
                    </div>
                    <div class="stat-item">
                        <div id="activityDistance" class="value">0.00</div>
                        <div class="label">DISTÂNCIA (KM)</div>
                    </div>
                </div>
            </div>
            <div class="activity-modal-buttons">
                <button class="pause-resume-btn" id="pauseResumeBtn"><i class="fas fa-pause"></i> Pausar</button>
                <button class="stop-activity-btn" id="stopActivityBtn"><i class="fas fa-stop"></i> Parar e Salvar</button>
            </div>
        </div>
    </div>

    <!-- Modal do Mapa -->
    <div class="modal" id="mapModal">
        <div class="modal-content">
            <span class="close-btn">&times;</span>
            <h3 id="mapModalTitle">Localização</h3>
            <div id="map" style="height: 400px; width: 100%; border-radius: 10px; margin-top: 15px;"></div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        // Seletores de Elementos Globais
        const body = document.body;
        const themeToggle = document.getElementById('theme-toggle');
        const menuToggle = document.getElementById('menu-toggle');
        const sideMenu = document.getElementById('side-menu');
        const closeMenuBtn = document.getElementById('close-menu-btn');
        const overlay = document.getElementById('overlay');
        const notification = document.getElementById('notification');
        const addChallengeBtn = document.querySelector('.add-challenge-btn');
        const challengesList = document.getElementById('challengesList');
        const filterButtons = document.querySelectorAll('.filter-btn');
        
        // Modal de Criação
        const challengeModal = document.getElementById('challengeModal');
        const challengeForm = document.getElementById('challengeForm');
        const typeOptions = document.querySelectorAll('.type-option');
        const activityTypeInput = document.getElementById('activityType');
        const targetLabel = document.getElementById('targetLabel');
        const targetValueInput = document.getElementById('targetValue');
        
        // Modal de Atividade
        const activityModal = document.getElementById('activityModal');
        const stopActivityBtn = document.getElementById('stopActivityBtn');
        const pauseResumeBtn = document.getElementById('pauseResumeBtn');
        const pausedOverlay = document.getElementById('pausedOverlay');

        // Modal do Mapa
        const mapModal = document.getElementById('mapModal');
        const carouselContainer = document.querySelector('.carousel-images');
        let map = null; 

        // Carrossel
        const carouselImages = document.querySelector('.carousel-images');
        const prevBtn = document.querySelector('.carousel .prev');
        const nextBtn = document.querySelector('.carousel .next');
        let currentIndex = 0;
        const totalImages = document.querySelectorAll('.carousel-image-wrapper').length;

        // Dados vindos do PHP
        let challenges = <?php echo json_encode($challenges); ?>;
        let totalXP = <?php echo $user_xp ?? 0; ?>;

        let currentFilter = 'all';
        let activityWatchId = null;
        let activityIntervalId = null;
        let currentActivity = {};

        // --- Lógica de Tema e UI Geral ---
        const applyTheme = (theme) => {
            const themeIcon = themeToggle.querySelector('i');
            if (theme === 'dark') {
                body.classList.add('dark-theme');
                themeIcon.classList.replace('fa-moon', 'fa-sun');
            } else {
                body.classList.remove('dark-theme');
                themeIcon.classList.replace('fa-sun', 'fa-moon');
            }
        };
        const openMenu = () => { sideMenu.classList.add('open'); overlay.classList.add('visible'); };
        const closeMenu = () => { sideMenu.classList.remove('open'); overlay.classList.remove('visible'); };
        const showNotification = (message, type = 'success') => {
            const icons = {
                success: 'fa-trophy',
                error: 'fa-exclamation-triangle'
            };
            notification.className = 'notification';
            notification.classList.add(type);
            notification.innerHTML = `<i class="fas ${icons[type]}"></i><span>${message}</span>`;
            notification.classList.add('show');
            setTimeout(() => {
                notification.classList.remove('show');
            }, 4000);
        };

        themeToggle.addEventListener('click', () => {
            const newTheme = body.classList.contains('dark-theme') ? 'light' : 'dark';
            applyTheme(newTheme);
            localStorage.setItem('theme', newTheme);
        });
        menuToggle.addEventListener('click', openMenu);
        closeMenuBtn.addEventListener('click', closeMenu);
        overlay.addEventListener('click', closeMenu);
        applyTheme(localStorage.getItem('theme') || 'light');
        
        window.addEventListener('click', (e) => {
            if (e.target === challengeModal) closeChallengeModal();
            if (e.target === mapModal) closeMapModal();
        });

        function updateCarousel() {
            if (carouselImages) {
               carouselImages.style.transform = `translateX(-${currentIndex * 100}%)`;
            }
        }
        if(nextBtn){
            nextBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                currentIndex = (currentIndex + 1) % totalImages;
                updateCarousel();
            });
        }
        if(prevBtn){
            prevBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                currentIndex = (currentIndex - 1 + totalImages) % totalImages;
                updateCarousel();
            });
        }

        // --- Lógica de Desafios ---
        const getActivityIcon = (type, status) => {
            if (status === 'completed') return `<i class="fas fa-trophy"></i>`;
            const icons = { run: 'fa-person-running', cycle: 'fa-bicycle', walk: 'fa-person-walking', gym: 'fa-dumbbell' };
            return `<i class="fas ${icons[type]}"></i>`;
        };

        const findChallengeById = (id) => challenges.find(c => c.id == id);

        const renderChallenges = (challengesToRender) => {
            challengesList.innerHTML = '';
            if (challengesToRender.length === 0) {
                challengesList.innerHTML = '<p style="text-align: center; color: var(--text-secondary);">Nenhuma atividade encontrada.</p>';
                return;
            }
            challengesToRender.forEach(challenge => {
                const el = document.createElement('div');
                el.className = 'challenge-item';
                if (challenge.status === 'completed') {
                    el.classList.add('completed');
                }
                el.dataset.id = challenge.id;
                el.dataset.type = challenge.type;
                const progress = Math.min((parseFloat(challenge.current) / parseFloat(challenge.target)) * 100, 100);
                const isDistance = ['run', 'cycle', 'walk'].includes(challenge.type);
                
                let footerContent = '';
                 if (challenge.status !== 'completed') {
                    if (isDistance) {
                        footerContent = `<div class="challenge-footer"><button class="start-activity-btn">Iniciar Atividade</button></div>`;
                    } else {
                        footerContent = `
                        <div class="challenge-footer gym-counter">
                            <button class="counter-btn minus-btn">-</button>
                            <span>${challenge.current} / ${challenge.target}</span>
                            <button class="counter-btn plus-btn">+</button>
                        </div>`;
                    }
                }

                el.innerHTML = `
                    <div class="challenge-info">
                        <div class="challenge-title"> ${getActivityIcon(challenge.type, challenge.status)} <span>${challenge.name}</span> </div>
                        <div class="challenge-actions"> <button class="delete-btn" aria-label="Excluir"><i class="fas fa-trash"></i></button> </div>
                    </div>
                    <div class="progress-details"> Progresso: <strong>${isDistance ? parseFloat(challenge.current).toFixed(2) : challenge.current} / ${challenge.target} ${isDistance ? 'km' : 'x'}</strong> </div>
                    <div class="progress-bar-container"><div class="progress-bar" style="width: ${progress}%"></div></div>
                    ${footerContent}
                `;
                challengesList.appendChild(el);
            });
        };

        const displayChallenges = () => {
            let filteredChallenges = challenges;
            if(currentFilter === 'in-progress') {
                filteredChallenges = challenges.filter(c => c.status === 'in-progress');
            } else if (currentFilter === 'completed') {
                filteredChallenges = challenges.filter(c => c.status === 'completed');
            }
            renderChallenges(filteredChallenges);
        };

        filterButtons.forEach(button => {
            button.addEventListener('click', () => {
                filterButtons.forEach(btn => btn.classList.remove('active'));
                button.classList.add('active');
                currentFilter = button.dataset.filter;
                displayChallenges();
            });
        });

        // --- Lógica do Modal de Criação ---
        const openChallengeModal = () => {
            challengeForm.reset();
            document.getElementById('modalTitle').textContent = 'Nova Atividade';
            challengeModal.classList.add('open');
            updateTypeSelection('run');
        };
        const closeChallengeModal = () => challengeModal.classList.remove('open');
        const updateTypeSelection = (type) => {
            activityTypeInput.value = type;
            typeOptions.forEach(opt => opt.classList.toggle('active', opt.dataset.type === type));
            const isDistance = ['run', 'cycle', 'walk'].includes(type);
            targetLabel.textContent = isDistance ? 'Distância (km)' : 'Repetições (x)';
            targetValueInput.placeholder = isDistance ? 'Ex: 5' : 'Ex: 50';
        };
        typeOptions.forEach(opt => opt.addEventListener('click', () => updateTypeSelection(opt.dataset.type)));
        
        challengeForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const formData = new FormData(challengeForm);

            fetch('home.php', { method: 'POST', body: formData })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    challenges.unshift(data.challenge);
                    displayChallenges();
                    closeChallengeModal();
                    showNotification('Nova meta salva com sucesso!', 'success');
                } else {
                    showNotification(data.message || 'Erro ao salvar a meta.', 'error');
                }
            })
            .catch(() => showNotification('Erro de comunicação com o servidor.', 'error'));
        });

        addChallengeBtn.addEventListener('click', openChallengeModal);
        challengeModal.querySelector('.close-btn').addEventListener('click', closeChallengeModal);

        // --- Lógica do Modal do Mapa ---
        const openMapModal = (lat, lon, name) => {
            document.getElementById('mapModalTitle').textContent = `Localização - ${name}`;
            mapModal.classList.add('open');
            
            const gymIcon = L.divIcon({
                html: '<i class="fas fa-dumbbell"></i>',
                className: 'leaflet-dumbbell-icon',
                iconSize: [32, 32],
                iconAnchor: [16, 16],
                popupAnchor: [0, -16]
            });

            const popupContent = `
                <b>${name}</b>
                <div class="leaflet-popup-actions">
                    <a href="https://www.google.com/maps?daddr=${lat},${lon}" target="_blank" class="leaflet-popup-button">Traçar Rota</a>
                    <a href="https://www.google.com/maps?q=${lat},${lon}" target="_blank" class="leaflet-popup-button">Ver no Google Maps</a>
                </div>
            `;

            setTimeout(() => {
                if (map) map.remove();
                map = L.map('map').setView([lat, lon], 15);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
                }).addTo(map);
                L.marker([lat, lon], { icon: gymIcon }).addTo(map).bindPopup(popupContent).openPopup();
                map.invalidateSize();
            }, 100);
        };
        const closeMapModal = () => {
            mapModal.classList.remove('open');
            if (map) { map.remove(); map = null; }
        };
        mapModal.querySelector('.close-btn').addEventListener('click', closeMapModal);
        carouselContainer.addEventListener('click', (e) => {
            const wrapper = e.target.closest('.carousel-image-wrapper');
            if (!wrapper) return;
            const { lat, lon, name } = wrapper.dataset;
            if (lat && lon && name) openMapModal(lat, lon, name);
        });

        // --- Lógica de Rastreamento de Atividade ---
        const haversineDistance = (coords1, coords2) => {
            const toRad = x => (x * Math.PI) / 180;
            const R = 6371;
            const dLat = toRad(coords2.latitude - coords1.latitude);
            const dLon = toRad(coords2.longitude - coords1.longitude);
            const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(toRad(coords1.latitude)) * Math.cos(toRad(coords2.latitude)) * Math.sin(dLon / 2) * Math.sin(dLon / 2);
            return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
        };
        const formatTime = (seconds) => {
            const h = Math.floor(seconds / 3600).toString().padStart(2, '0');
            const m = Math.floor((seconds % 3600) / 60).toString().padStart(2, '0');
            const s = Math.floor(seconds % 60).toString().padStart(2, '0');
            return `${h}:${m}:${s}`;
        };

        const completeChallenge = (challenge) => {
            if (!challenge || challenge.status === 'completed') return;

            fetch('home.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'complete_challenge', id: challenge.id })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const completedChallenge = findChallengeById(challenge.id);
                    if(completedChallenge) {
                        completedChallenge.status = 'completed';
                        totalXP += data.xpGained;
                        showNotification(`Meta "${challenge.name}" concluída! +${data.xpGained} XP!`, 'success');
                        displayChallenges();
                    }
                } else {
                    showNotification(data.message || 'Erro ao completar o desafio.', 'error');
                }
            })
            .catch(() => showNotification('Erro de comunicação ao completar o desafio.', 'error'));
        };
        
        const updateProgressOnServer = (id, current) => {
            fetch('home.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'update_challenge_progress', id, current })
            });
        };

        const resumeActivity = () => {
            currentActivity.isPaused = false;
            currentActivity.lastStartTime = Date.now();
            pauseResumeBtn.innerHTML = '<i class="fas fa-pause"></i> Pausar';
            
            activityIntervalId = setInterval(() => {
                const currentSegmentSeconds = (Date.now() - currentActivity.lastStartTime) / 1000;
                const totalSeconds = currentActivity.elapsedSeconds + currentSegmentSeconds;
                document.getElementById('activityTimer').textContent = formatTime(totalSeconds);
            }, 1000);

            activityWatchId = navigator.geolocation.watchPosition(
                (position) => {
                    if (currentActivity.lastPosition) {
                        const newDistance = haversineDistance(currentActivity.lastPosition.coords, position.coords);
                        currentActivity.totalDistance += newDistance;
                        document.getElementById('activityDistance').textContent = currentActivity.totalDistance.toFixed(2);
                    }
                    currentActivity.lastPosition = position;
                },
                (error) => { showNotification('Erro ao obter localização.', 'error'); stopTracking(); },
                { enableHighAccuracy: true }
            );
        };
        
        const startTracking = (challenge) => {
            currentActivity = {
                challengeId: challenge.id,
                totalDistance: parseFloat(challenge.current) || 0,
                lastPosition: null,
                isPaused: false,
                elapsedSeconds: 0,
                lastStartTime: 0
            };
            document.getElementById('activityTitle').textContent = challenge.name;
            document.getElementById('activityIcon').innerHTML = getActivityIcon(challenge.type);
            document.getElementById('activityTimer').textContent = '00:00:00';
            document.getElementById('activityDistance').textContent = parseFloat(challenge.current).toFixed(2);
            activityModal.classList.add('open');
            resumeActivity();
        };

        const pauseTracking = () => {
            if (currentActivity.isPaused) return;
            currentActivity.isPaused = true;
            currentActivity.elapsedSeconds += (Date.now() - currentActivity.lastStartTime) / 1000;
            
            const challenge = findChallengeById(currentActivity.challengeId);
            if (challenge) {
                challenge.current = currentActivity.totalDistance;
                updateProgressOnServer(challenge.id, challenge.current);
                displayChallenges();
            }

            if (activityWatchId) navigator.geolocation.clearWatch(activityWatchId);
            if (activityIntervalId) clearInterval(activityIntervalId);
            activityWatchId = null;
            activityIntervalId = null;
            pauseResumeBtn.innerHTML = '<i class="fas fa-play"></i> Retomar';
        };

        const stopTracking = () => {
            if (!currentActivity.challengeId) return;
            
            if (!currentActivity.isPaused) {
                currentActivity.elapsedSeconds += (Date.now() - currentActivity.lastStartTime) / 1000;
            }

            if (activityWatchId) navigator.geolocation.clearWatch(activityWatchId);
            if (activityIntervalId) clearInterval(activityIntervalId);
            
            const challenge = findChallengeById(currentActivity.challengeId);
            if (challenge) {
                challenge.current = currentActivity.totalDistance;
                
                if (challenge.current >= challenge.target) {
                   completeChallenge(challenge);
                } else {
                    updateProgressOnServer(challenge.id, challenge.current);
                    displayChallenges();
                }
            }

            activityModal.classList.remove('open');
            activityWatchId = null;
            activityIntervalId = null;
            currentActivity = {};
        };

        pauseResumeBtn.addEventListener('click', () => {
            if (currentActivity.isPaused) {
                resumeActivity();
            } else {
                pauseTracking();
            }
        });
        stopActivityBtn.addEventListener('click', stopTracking);
        
        challengesList.addEventListener('click', (e) => {
            const item = e.target.closest('.challenge-item');
            if (!item) return;
            
            const id = parseInt(item.dataset.id);
            const challenge = findChallengeById(id);
            if(!challenge) return;

            if (e.target.closest('.delete-btn')) {
                if (confirm('Tem certeza que deseja excluir esta meta?')) {
                     fetch('home.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'delete_challenge', id: id })
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            challenges = challenges.filter(c => c.id != id);
                            displayChallenges();
                        } else {
                            showNotification('Erro ao excluir a meta.', 'error');
                        }
                    });
                }
            } else if (e.target.closest('.start-activity-btn')) {
                if (!navigator.geolocation) { showNotification('Geolocalização não é suportada.', 'error'); return; }
                navigator.geolocation.getCurrentPosition(
                    () => startTracking(challenge),
                    () => showNotification('Por favor, ative a permissão de localização.', 'error')
                );
            } else if (e.target.closest('.plus-btn')) {
                challenge.current = parseInt(challenge.current) + 1;
                if (challenge.current >= challenge.target) {
                    completeChallenge(challenge);
                } else {
                    updateProgressOnServer(challenge.id, challenge.current);
                    displayChallenges();
                }
            } else if (e.target.closest('.minus-btn')) {
                if (challenge.current > 0) {
                    challenge.current = parseInt(challenge.current) - 1;
                    updateProgressOnServer(challenge.id, challenge.current);
                    displayChallenges();
                }
            }
        });

        // Inicialização
        displayChallenges();
    });
    </script>
</body>
</html>

