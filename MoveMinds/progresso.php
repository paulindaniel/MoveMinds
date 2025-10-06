<?php
// --- INICIA A SESSÃO UMA ÚNICA VEZ NO TOPO DO SCRIPT ---
session_start();

// --- ROTEADOR DE API INTERNO ---
if (isset($_GET['action']) || $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Ações de API precisam de um usuário logado
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401); // Unauthorized
        echo json_encode(['error' => 'Usuário não autenticado']);
        exit;
    }
    
    $servername = "localhost"; $username = "root"; $password = ""; $dbname = "moveminds";
    $conn = new PDO("mysql:host=$servername;dbname=$dbname;charset=utf8mb4", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $userId = $_SESSION['user_id'];

    // --- Ação para buscar amigos ---
    if (isset($_GET['action']) && $_GET['action'] === 'search') {
        header('Content-Type: application/json');
        if (!isset($_GET['q']) || strlen($_GET['q']) < 3) {
            echo json_encode([]);
            exit;
        }
        $searchTerm = '%' . $_GET['q'] . '%';
        // A query agora verifica o status da amizade para exibir "Pendente" ou "Amigos"
        $stmt = $conn->prepare("
            SELECT u.id, u.fullName, u.photo_path, f.status AS friendship_status
            FROM users u
            LEFT JOIN friends f ON (f.user_one_id = :userId AND f.user_two_id = u.id) OR (f.user_one_id = u.id AND f.user_two_id = :userId)
            WHERE (u.fullName LIKE :term OR u.nickname LIKE :term) AND u.id != :userId
            LIMIT 10
        ");
        $stmt->execute(['term' => $searchTerm, 'userId' => $userId]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        exit;
    }

    // --- Ações POST (Adicionar, Aceitar, Recusar) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json');
        $data = json_decode(file_get_contents('php://input'), true);

        // Ação para adicionar amigo
        if (isset($data['action']) && $data['action'] === 'add_friend') {
            $friendId = (int)$data['friend_id'];
            $stmt = $conn->prepare("SELECT id FROM friends WHERE (user_one_id = :u1 AND user_two_id = :u2) OR (user_one_id = :u2 AND user_two_id = :u1)");
            $stmt->execute(['u1' => $userId, 'u2' => $friendId]);
            if (!$stmt->fetch()) {
                $stmt = $conn->prepare("INSERT INTO friends (user_one_id, user_two_id, status) VALUES (:u1, :u2, 'pending')");
                $stmt->execute(['u1' => $userId, 'u2' => $friendId]);
            }
            echo json_encode(['success' => true]);
            exit;
        }
        
        // Ação para responder a um pedido
        if (isset($data['action']) && $data['action'] === 'handle_request') {
            $friendId = (int)$data['friend_id'];
            $decision = $data['decision'];
            if ($decision === 'accept') {
                $stmt = $conn->prepare("UPDATE friends SET status = 'accepted' WHERE user_one_id = :friendId AND user_two_id = :userId");
                $stmt->execute(['friendId' => $friendId, 'userId' => $userId]);
            } else { // 'decline'
                $stmt = $conn->prepare("DELETE FROM friends WHERE user_one_id = :friendId AND user_two_id = :userId");
                $stmt->execute(['friendId' => $friendId, 'userId' => $userId]);
            }
            echo json_encode(['success' => true]);
            exit;
        }
    }
}


// --- LÓGICA DE CARREGAMENTO DA PÁGINA ---
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$servername = "localhost"; $username = "root"; $password = ""; $dbname = "moveminds";
$userId = $_SESSION['user_id'];
$conn = null;
try {
    $conn = new PDO("mysql:host=$servername;dbname=$dbname;charset=utf8mb4", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Erro na conexão com o banco de dados: " . $e->getMessage());
}

$responseData = [
    'profile' => ['name' => 'Usuário', 'level' => 1, 'current_xp' => 0, 'xp_for_next_level' => 100],
    'stats' => ['challenges' => 0, 'points' => 0, 'streak' => 0],
    'achievements' => [],
    'weekly_activity' => array_fill(0, 7, 0),
    'friends_leaderboard' => [],
    'friend_suggestions' => [],
    'friend_requests' => [],
    'current_user_id' => $userId // Adicionado ID do usuário atual para o JS
];

if ($conn) {
    // Buscar perfil
    $stmt = $conn->prepare("SELECT fullName, level, xp FROM users WHERE id = :id");
    $stmt->execute(['id' => $userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        $responseData['profile'] = [
            'name' => $user['fullName'], 'level' => $user['level'], 'current_xp' => $user['xp'],
            'xp_for_next_level' => $user['level'] * 1000
        ];
        $responseData['stats']['points'] = $user['xp'];
    }

    // --- NOVA LÓGICA PARA CALCULAR A SEQUÊNCIA DE DIAS (STREAK) ---
    try {
        $stmt = $conn->prepare("
            SELECT DISTINCT activity_date 
            FROM user_activity 
            WHERE user_id = :id 
            ORDER BY activity_date DESC
        ");
        $stmt->execute(['id' => $userId]);
        $activityDates = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $streak = 0;
        if (!empty($activityDates)) {
            $today = new DateTime();
            $today->setTime(0,0,0);
            
            $lastActivityDate = new DateTime($activityDates[0]);
            $diff = $today->diff($lastActivityDate)->days;

            if ($diff <= 1) { // A atividade mais recente foi hoje ou ontem
                $streak = 1;
                $previousDate = $lastActivityDate;
                for ($i = 1; $i < count($activityDates); $i++) {
                    $currentDate = new DateTime($activityDates[$i]);
                    if ($previousDate->diff($currentDate)->days == 1) {
                        $streak++;
                        $previousDate = $currentDate;
                    } else {
                        break; // A sequência foi quebrada
                    }
                }
            }
        }
        $responseData['stats']['streak'] = $streak;

        // Opcional: Salvar a streak no banco para não recalcular sempre
        $stmt_update_streak = $conn->prepare("UPDATE users SET streak = :streak WHERE id = :id");
        $stmt_update_streak->execute(['streak' => $streak, 'id' => $userId]);

    } catch (Exception $e) {
        error_log("Erro ao calcular a streak: " . $e->getMessage());
    }
    // --- FIM DA LÓGICA DA STREAK ---


    // Buscar pedidos de amizade pendentes para o usuário atual
    try {
        $stmt = $conn->prepare("
            SELECT u.id, u.fullName, u.photo_path 
            FROM users u 
            JOIN friends f ON u.id = f.user_one_id 
            WHERE f.user_two_id = :userId AND f.status = 'pending'
        ");
        $stmt->execute(['userId' => $userId]);
        $responseData['friend_requests'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) { error_log("Erro ao buscar pedidos de amizade: " . $e->getMessage()); }

    // Demais buscas...
    try {
        $stmt = $conn->prepare("SELECT achievement_id FROM user_achievements WHERE user_id = :id");
        $stmt->execute(['id' => $userId]);
        $responseData['achievements'] = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) { error_log("Erro ao buscar conquistas: " . $e->getMessage()); }
    
    try {
        // Contar desafios concluídos
        $stmt_challenges = $conn->prepare("SELECT COUNT(id) FROM challenges WHERE user_id = :id AND status = 'completed'");
        $stmt_challenges->execute(['id' => $userId]);
        $responseData['stats']['challenges'] = $stmt_challenges->fetchColumn();

        // --- LÓGICA ATUALIZADA: Buscar XP ganho na semana ---
        $stmt = $conn->prepare("SELECT DAYOFWEEK(log_date) as day_index, SUM(xp_amount) as total_xp FROM xp_log WHERE user_id = :id AND log_date >= CURDATE() - INTERVAL 6 DAY GROUP BY log_date");
        $stmt->execute(['id' => $userId]);
        foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $xp_log) {
            // Ajusta o índice do dia da semana (MySQL: 1=Domingo, JS: 0=Segunda)
            $js_day_index = ($xp_log['day_index'] == 1) ? 6 : $xp_log['day_index'] - 2;
            $responseData['weekly_activity'][$js_day_index] = (int)$xp_log['total_xp'];
        }

    } catch (Exception $e) { error_log("Erro ao buscar dados da semana: " . $e->getMessage()); }

    try {
        // --- LÓGICA DO RANKING POR XP TOTAL ---
        $stmt = $conn->prepare("
            SELECT
                u.id,
                u.fullName,
                u.level,
                u.xp as total_xp,
                u.photo_path as avatar_url
            FROM
                users u
            WHERE
                u.id = :userId OR u.id IN (
                    SELECT user_two_id FROM friends WHERE user_one_id = :userId AND status = 'accepted'
                    UNION
                    SELECT user_one_id FROM friends WHERE user_two_id = :userId AND status = 'accepted'
                )
            ORDER BY
                total_xp DESC
        ");
        $stmt->execute(['userId' => $userId]);
        $responseData['friends_leaderboard'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    } catch (Exception $e) { 
        error_log("Erro ao buscar ranking de amigos: " . $e->getMessage()); 
        $responseData['friends_leaderboard'] = []; 
    }

    try {
        $stmt = $conn->prepare("SELECT u.id, u.fullName, u.photo_path FROM users u WHERE u.id != :id AND u.id NOT IN (SELECT user_two_id FROM friends WHERE user_one_id = :id UNION SELECT user_one_id FROM friends WHERE user_two_id = :id) ORDER BY RAND() LIMIT 5");
        $stmt->execute(['id' => $userId]);
        $responseData['friend_suggestions'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) { error_log("Erro ao buscar sugestões de amigos: " . $e->getMessage()); }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Move Minds - Progresso</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" xintegrity="sha512-SnH5WK+bZxgPHs44uWIX+LLJAJ9/2PkPKZ5QiAj6Ta86w+fsb2TkcmfRyVX3pBnMFcV7oQPJkl9QevSCWr3W6A==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <style>
        :root {
            --body-bg: #f0f2f5; --app-bg: #ffffff; --text-primary: #1c1e21; --text-secondary: #65676b;
            --border-color: #e0e0e0; --header-icon-color: #606770; --search-bg: #f0f2f5; --card-bg: #ffffff;
            --card-border: #ddd; --btn-dark-bg: #343a40; --btn-primary-bg: #000000; --footer-bg: #ffffff;
            --footer-icon-inactive: #65676b; --footer-icon-active: #000000; --check-icon-color: #28a745;
            --special-icon-bg: #343a40; --special-icon-color: #ffffff; --special-icon-active-bg: #000000;
            --menu-bg: #ffffff; --overlay-bg: rgba(0, 0, 0, 0.5); --tooltip-bg: #333; --tooltip-color: white;
            --badge-bg: var(--btn-primary-bg); --badge-color: white; --notification-color: #e41e3f;
            --rank-gold: #FFD700; --rank-silver: #C0C0C0; --rank-bronze: #CD7F32;
        }
        .dark-theme {
            --body-bg: #1e1e1e; --app-bg: #2c2c2c; --text-primary: #f0f0f0; --text-secondary: #b0b0b0;
            --border-color: #3f3f3f; --header-icon-color: #f0f0f0; --search-bg: #3f3f3f; --card-bg: #3a3a3a;
            --card-border: #4a4a4a; --btn-dark-bg: #1e1e1e; --btn-primary-bg: #f0f0f0; --footer-bg: #1e1e1e;
            --footer-icon-inactive: #888; --footer-icon-active: #ffffff; --check-icon-color: #4CAF50;
            --special-icon-bg: #f0f0f0; --special-icon-color: #1e1e1e; --special-icon-active-bg: #ffffff;
            --menu-bg: #2c2c2c; --tooltip-bg: #f0f0f0; --tooltip-color: #1e1e1e; --badge-bg: #f0f0f0; --badge-color: #1e1e1e;
        }
        body { font-family: 'Inter', Arial, sans-serif; margin: 0; background-color: var(--body-bg); display: flex; justify-content: center; min-height: 100vh; }
        .main-container { width: 100%; max-width: 1200px; background-color: var(--app-bg); color: var(--text-primary); box-shadow: 0 0 20px rgba(0,0,0,0.1); display: flex; flex-direction: column; position: relative; padding-bottom: 75px; overflow-x: hidden; }
        .header { display: flex; align-items: center; justify-content: space-between; padding: 15px 20px; background-color: var(--app-bg); border-bottom: 1px solid var(--border-color); position: sticky; top: 0; z-index: 100; }
        .header .menu-toggle { font-size: 22px; color: var(--header-icon-color); cursor: pointer; }
        .header .logo { width: 35px; height: 35px; border-radius: 50%; object-fit: cover; }
        .header .search-bar { flex-grow: 1; max-width: 450px; display: flex; align-items: center; background-color: var(--search-bg); border-radius: 20px; padding: 8px 12px; margin: 0 15px; }
        .search-bar i { color: var(--text-secondary); margin-right: 8px; font-size: 0.9em; }
        .search-bar input { flex-grow: 1; background: none; border: none; color: var(--text-primary); font-size: 14px; outline: none; }
        .header-right { display: flex; align-items: center; gap: 20px; }
        .header-icon-wrapper { position: relative; font-size: 22px; color: var(--header-icon-color); cursor: pointer; }
        .notification-badge { position: absolute; top: -5px; right: -8px; background-color: var(--notification-color); color: white; border-radius: 50%; width: 18px; height: 18px; font-size: 10px; font-weight: bold; display: flex; justify-content: center; align-items: center; border: 2px solid var(--app-bg); }
        .side-menu { position: fixed; top: 0; left: 0; width: 280px; height: 100%; background-color: var(--menu-bg); z-index: 1002; transform: translateX(-100%); transition: transform 0.3s ease-in-out; display: flex; flex-direction: column; padding: 20px; box-shadow: 4px 0px 15px rgba(0,0,0,0.1); }
        .side-menu.open { transform: translateX(0); }
        .menu-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
        .menu-header .logo-menu { font-weight: bold; font-size: 20px; color: var(--text-primary); }
        .close-menu-btn { font-size: 28px; cursor: pointer; color: var(--text-secondary); }
        .side-menu nav ul { list-style: none; padding: 0; margin: 0; }
        .side-menu nav a { display: block; padding: 15px 10px; color: var(--text-primary); text-decoration: none; font-size: 18px; border-radius: 8px; position: relative;}
        .side-menu nav a:hover { background-color: var(--search-bg); }
        .side-menu nav a i { margin-right: 15px; width: 24px; text-align: center; color: var(--text-secondary); }
        .cart-badge { background-color: var(--badge-bg); color: var(--badge-color); border-radius: 50%; padding: 1px 5px; font-size: 10px; font-weight: bold; position: absolute; }
        .menu-cart-badge { top: 12px; right: 12px; }
        .overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background-color: var(--overlay-bg); z-index: 1001; opacity: 0; visibility: hidden; transition: opacity 0.3s ease; }
        .overlay.visible { opacity: 1; visibility: visible; }
        .theme-toggle-fab { position: fixed; bottom: 95px; right: 25px; width: 50px; height: 50px; background-color: var(--special-icon-bg); color: var(--special-icon-color); border-radius: 50%; display: grid; place-items: center; font-size: 22px; cursor: pointer; z-index: 999; box-shadow: 0 4px 12px rgba(0,0,0,0.15); }
        .page-content { padding: 20px; }
        .section-title { text-align: center; font-size: 18px; color: var(--text-secondary); margin: 25px 0 20px; font-weight: 600; text-transform: uppercase; letter-spacing: 1.5px; }
        .profile-summary, .stat-card, .chart-container, .achievement-badge .icon-wrapper, .friends-leaderboard-container { background-color: var(--card-bg); border: 1px solid var(--border-color); border-radius: 12px; }
        .profile-summary { text-align: center; padding: 20px; margin-bottom: 25px; }
        .profile-summary h1 { margin: 0 0 5px 0; font-size: 24px; }
        .profile-summary .level { font-size: 16px; font-weight: 600; color: var(--check-icon-color); margin-bottom: 15px; }
        .xp-bar-container { background: var(--search-bg); border-radius: 10px; height: 12px; overflow: hidden; }
        .xp-bar { background: var(--check-icon-color); height: 100%; width: 0%; border-radius: 10px; transition: width 0.8s ease-in-out; }
        .xp-text { font-size: 12px; margin-top: 5px; color: var(--text-secondary); }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px; margin-bottom: 25px; }
        .stat-card { padding: 20px; text-align: center; }
        .stat-card i { font-size: 28px; color: var(--btn-primary-bg); margin-bottom: 10px; }
        .stat-card .value { font-size: 24px; font-weight: bold; margin-bottom: 5px; }
        .stat-card .label { font-size: 14px; color: var(--text-secondary); }
        .achievements-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(80px, 1fr)); gap: 15px; }
        .achievement-badge { text-align: center; position: relative; }
        .achievement-badge .icon-wrapper { width: 70px; height: 70px; border-radius: 50%; display: grid; place-items: center; margin: 0 auto 10px auto; }
        .achievement-badge i { font-size: 32px; color: var(--check-icon-color); }
        .achievement-badge.locked .icon-wrapper { background-color: var(--search-bg); }
        .achievement-badge.locked i { color: var(--text-secondary); opacity: 0.5; }
        .achievement-badge .label { font-size: 12px; font-weight: 500; }
        .achievement-badge::after { content: attr(data-tooltip); position: absolute; bottom: 110%; left: 50%; transform: translateX(-50%); background-color: var(--tooltip-bg); color: var(--tooltip-color); padding: 8px 12px; border-radius: 6px; font-size: 12px; white-space: nowrap; z-index: 10; opacity: 0; visibility: hidden; pointer-events: none; }
        .achievement-badge:hover::after { opacity: 1; visibility: visible; }
        .chart-container { padding: 20px; }
        .chart { display: flex; justify-content: space-around; align-items: flex-end; height: 150px; border-bottom: 2px solid var(--border-color); padding-bottom: 5px; }
        .chart-bar { width: 12%; background-color: var(--btn-primary-bg); border-radius: 5px 5px 0 0; position: relative; transition: height 0.8s cubic-bezier(0.25, 1, 0.5, 1); height: 0%; }
        .bar-value { position: absolute; top: -25px; left: 50%; transform: translateX(-50%); background: var(--btn-dark-bg); color: white; padding: 2px 5px; border-radius: 4px; font-size: 12px; opacity: 0; transition: opacity .2s; }
        .chart-bar:hover .bar-value { opacity: 1; }
        .chart-labels { display: flex; justify-content: space-around; font-size: 12px; color: var(--text-secondary); margin-top: 10px; }
        
        /* === Estilos do Ranking Profissional === */
        .friends-leaderboard-container { 
            padding: 20px; 
            background-color: var(--search-bg); /* Fundo sutil para destacar a seção */
        }
        .leaderboard-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-bottom: 15px; border-bottom: 1px solid var(--border-color); }
        .leaderboard-header h3 { margin: 0; font-size: 20px; font-weight: 700; }
        .add-friend-btn { background-color: var(--check-icon-color); color: white; border: none; padding: 10px 16px; border-radius: 25px; cursor: pointer; font-size: 14px; font-weight: 600; display: flex; align-items: center; gap: 8px; transition: transform 0.2s, box-shadow 0.2s; }
        .add-friend-btn:hover { transform: translateY(-2px); box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
        
        .leaderboard-list { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 12px; }
        .leaderboard-item { 
            display: flex; 
            align-items: center;
            background-color: var(--card-bg);
            padding: 12px 16px;
            border-radius: 12px; 
            border: 1px solid var(--border-color);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .leaderboard-item:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.08);
        }

        .leaderboard-rank { font-size: 16px; font-weight: 700; color: var(--text-secondary); width: 32px; height: 32px; display: grid; place-items: center; border-radius: 50%; background-color: var(--search-bg); flex-shrink: 0; }
        .leaderboard-rank .fa-trophy { font-size: 18px; }
        .rank-gold { color: var(--rank-gold); }
        .rank-silver { color: var(--rank-silver); }
        .rank-bronze { color: var(--rank-bronze); }

        .leaderboard-avatar { width: 50px; height: 50px; border-radius: 50%; object-fit: cover; margin: 0 15px; flex-shrink: 0; border: 3px solid transparent; }
        
        .leaderboard-info { flex-grow: 1; }
        .leaderboard-info .name { font-weight: 600; font-size: 16px; }
        .leaderboard-info .xp { font-size: 14px; color: var(--text-secondary); }
        .leaderboard-xp { font-size: 20px; font-weight: 700; color: var(--text-primary); flex-shrink: 0; letter-spacing: -0.5px; }
        .leaderboard-item-placeholder { text-align: center; color: var(--text-secondary); padding: 30px 20px; background-color: var(--card-bg); border-radius: 12px; }

        /* Destaques do Pódio */
        .leaderboard-item.rank-1, .leaderboard-item.rank-2, .leaderboard-item.rank-3 {
            border-width: 2px;
        }
        .leaderboard-item.rank-1 { border-color: var(--rank-gold); box-shadow: 0 0 15px rgba(255, 215, 0, 0.3); }
        .leaderboard-item.rank-2 { border-color: var(--rank-silver); box-shadow: 0 0 15px rgba(192, 192, 192, 0.3); }
        .leaderboard-item.rank-3 { border-color: var(--rank-bronze); box-shadow: 0 0 15px rgba(205, 127, 50, 0.3); }
        
        .leaderboard-item.rank-1 .leaderboard-avatar, .leaderboard-item.rank-1 .avatar-placeholder { border-color: var(--rank-gold); }
        .leaderboard-item.rank-2 .leaderboard-avatar, .leaderboard-item.rank-2 .avatar-placeholder { border-color: var(--rank-silver); }
        .leaderboard-item.rank-3 .leaderboard-avatar, .leaderboard-item.rank-3 .avatar-placeholder { border-color: var(--rank-bronze); }
        
        .leaderboard-item.current-user {
            border-color: var(--check-icon-color);
            background-color: color-mix(in srgb, var(--check-icon-color) 10%, var(--card-bg));
        }
        .dark-theme .leaderboard-item.current-user {
            background-color: color-mix(in srgb, var(--check-icon-color) 20%, var(--card-bg));
        }
        
        .avatar-placeholder {
            display: grid;
            place-items: center;
            background-color: var(--search-bg);
            color: var(--text-secondary);
            border-radius: 50%;
            flex-shrink: 0;
        }
        .leaderboard-list .avatar-placeholder {
            width: 50px;
            height: 50px;
            font-size: 24px;
            margin: 0 15px;
            border: 3px solid transparent;
        }
        .modal-content .avatar-placeholder {
            width: 40px;
            height: 40px;
            font-size: 20px;
            margin-right: 15px;
        }
        /* === Fim dos Estilos do Ranking === */

        /* === Estilos Modernos para Pop-ups === */
        .modal-overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background-color: rgba(0, 0, 0, 0.3);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            display: flex; justify-content: center; align-items: center;
            z-index: 1002;
            opacity: 0; visibility: hidden;
            transition: opacity 0.3s ease, visibility 0.3s ease;
            padding: 20px;
            box-sizing: border-box; 
        }
        .modal-overlay:not(.hidden) { opacity: 1; visibility: visible; }
        .modal-content {
            background-color: var(--app-bg);
            padding: 20px;
            border-radius: 20px;
            border: 1px solid var(--border-color);
            width: 100%; 
            max-width: 400px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            transform: scale(0.95) translateY(10px);
            transition: transform 0.3s cubic-bezier(0.165, 0.84, 0.44, 1), opacity 0.3s ease;
            opacity: 0;
            position: relative;
        }
        .modal-overlay:not(.hidden) .modal-content { transform: scale(1) translateY(0); opacity: 1; }
        .close-modal-btn { position: absolute; top: 15px; right: 15px; background: var(--search-bg); color: var(--text-secondary); border: none; border-radius: 50%; width: 30px; height: 30px; display: grid; place-items: center; font-size: 16px; cursor: pointer; transition: background-color 0.2s; }
        .close-modal-btn:hover { background-color: var(--border-color); }
        .modal-content h2 { margin-top: 0; margin-bottom: 8px; text-align: center; font-size: 22px; font-weight: 600; }
        .modal-subtitle { text-align: center; color: var(--text-secondary); margin-top: 0; margin-bottom: 25px; font-size: 14px; }
        .search-friend-form { display: flex; gap: 10px; margin-bottom: 20px; }
        .search-friend-form input { flex-grow: 1; border: 1px solid var(--border-color); background-color: var(--search-bg); border-radius: 12px; padding: 12px; font-size: 16px; color: var(--text-primary); }
        .search-friend-form button { background-color: var(--btn-primary-bg); color: var(--special-icon-color); border: none; border-radius: 12px; padding: 0 15px; cursor: pointer; }
        .friend-search-results { max-height: 250px; overflow-y: auto; }
        .friend-results-title { font-size: 16px; font-weight: 600; color: var(--text-primary); margin-bottom: 10px; padding-bottom: 10px; border-bottom: 1px solid var(--border-color); }
        .search-result-item, .request-item { display: flex; align-items: center; padding: 10px; border-radius: 12px; transition: background-color 0.2s ease; }
        .search-result-item:hover, .request-item:hover { background-color: var(--search-bg); }
        .search-result-item img, .request-item img { width: 40px; height: 40px; border-radius: 50%; margin-right: 15px; }
        .search-result-info, .request-item .name { flex-grow: 1; font-weight: 600; }
        .add-friend-action-btn { background-color: var(--btn-primary-bg); color: var(--special-icon-color); border: none; padding: 8px 16px; border-radius: 20px; cursor: pointer; font-weight: 600; transition: transform 0.2s ease; font-size: 14px; }
        .add-friend-action-btn.sent { background-color: var(--search-bg); color: var(--text-secondary); cursor: not-allowed; }
        .request-actions { display: flex; gap: 10px; margin-left: auto; }
        .request-actions button { border: none; border-radius: 50%; width: 40px; height: 40px; display: grid; place-items: center; cursor: pointer; font-size: 16px; transition: transform 0.2s ease, background-color 0.2s ease; }
        .add-friend-action-btn:hover, .request-actions button:hover { transform: scale(1.1); }
        .accept-btn { background-color: var(--check-icon-color); color: white; }
        .decline-btn { background-color: var(--search-bg); color: var(--text-primary); }
        .dark-theme .decline-btn { background-color: #4a4a4a; }
        /* === Fim dos Estilos Modernos para Pop-ups === */

        .footer-nav { position: fixed; bottom: 0; left: 50%; transform: translateX(-50%); width: 100%; max-width: 1200px; display: flex; justify-content: space-around; align-items: flex-end; background-color: var(--footer-bg); padding: 8px 0; border-top: 1px solid var(--border-color); z-index: 998; }
        .nav-item { display: flex; flex-direction: column; align-items: center; text-decoration: none; color: var(--footer-icon-inactive); font-size: 10px; padding: 5px; flex: 1; text-align: center; }
        .nav-item i { font-size: 20px; margin-bottom: 4px; }
        .nav-item.active { color: var(--footer-icon-active); }
        .nav-item:hover:not(.active) { color: var(--text-primary); }
        .nav-item.special-item { position: relative; }
        .nav-item.special-item .icon-wrapper { background-color: var(--special-icon-bg); border-radius: 50%; width: 50px; height: 50px; display: flex; justify-content: center; align-items: center; margin-bottom: 2px; margin-top: -25px; border: 4px solid var(--footer-bg); box-shadow: 0 -3px 6px rgba(0,0,0,0.1); }
        .nav-item.special-item .icon-wrapper i { font-size: 24px; color: var(--special-icon-color); margin-bottom: 0; }
        .nav-item.special-item.active .icon-wrapper { background-color: var(--special-icon-active-bg); }
        .nav-item.special-item.active span { color: var(--footer-icon-active); }
    </style>
</head>
<body>
    <div id="side-menu" class="side-menu">
        <div class="menu-header"> <span class="logo-menu">Move Minds</span> <span id="close-menu-btn" class="close-menu-btn">&times;</span> </div>
        <nav>
            <ul>
                <li><a href="home.php"><i class="fas fa-home"></i>Início</a></li>
                <li><a href="shop.html"><i class="fas fa-rocket"></i>Planos</a></li>
                <li><a href="shop.html"><i class="fas fa-shopping-bag"></i>Produtos</a></li>
                <li><a href="progresso.php"><i class="fas fa-chart-line"></i>Progresso</a></li>
                <li><a href="carrinho.php"><i class="fas fa-shopping-cart"></i>Carrinho <span id="menu-cart-badge" class="cart-badge menu-cart-badge">0</span></a></li>
                <li><a href="perfil.php"><i class="fas fa-user-circle"></i>Perfil</a></li>
                <li><a href="config.php"><i class="fas fa-cog"></i>Configurações</a></li>
            </ul>
        </nav>
    </div>
    <div class="main-container" id="main-container">
        <header class="header">
            <i class="fas fa-bars menu-toggle" id="menu-toggle"></i>
            <div class="search-bar"><i class="fas fa-search"></i><input type="text" placeholder="Buscar"></div>
            <div class="header-right">
                <div id="friend-requests-icon" class="header-icon-wrapper">
                    <i class="fas fa-bell"></i>
                    <span id="friend-requests-badge" class="notification-badge" style="display: none;">0</span>
                </div>
                <img src="./assets/logo.png" alt="Logo MN" class="logo">
            </div>
        </header>
        <div class="theme-toggle-fab" id="theme-toggle"><i class="fas fa-moon"></i></div>
        <div class="page-content">
            <section class="profile-summary">
                <h1 id="user-name">Carregando...</h1>
                <p class="level" id="user-level">Nível 0</p>
                <div class="xp-bar-container"><div class="xp-bar" id="xp-bar"></div></div>
                <p class="xp-text" id="xp-text">0 / 0 XP</p>
            </section>
            <section class="stats-grid">
                <div class="stat-card"><i class="fas fa-trophy"></i><p class="value" id="stat-challenges">0</p><p class="label">Desafios Concluídos</p></div>
                <div class="stat-card"><i class="fas fa-star"></i><p class="value" id="stat-points">0</p><p class="label">Pontos Totais</p></div>
                <div class="stat-card"><i class="fas fa-fire"></i><p class="value" id="stat-streak">0 Dias</p><p class="label">Sequência de Treino</p></div>
            </section>
            <h2 class="section-title">XP Ganho na Semana</h2>
            <section class="chart-container">
                <div class="chart">
                    <div class="chart-bar"><div class="bar-value"></div></div><div class="chart-bar"><div class="bar-value"></div></div>
                    <div class="chart-bar"><div class="bar-value"></div></div><div class="chart-bar"><div class="bar-value"></div></div>
                    <div class="chart-bar"><div class="bar-value"></div></div><div class="chart-bar"><div class="bar-value"></div></div>
                    <div class="chart-bar"><div class="bar-value"></div></div>
                </div>
                <div class="chart-labels"><span>Seg</span><span>Ter</span><span>Qua</span><span>Qui</span><span>Sex</span><span>Sáb</span><span>Dom</span></div>
            </section>
            <h2 class="section-title">Pódio dos Amigos</h2>
            <section class="friends-leaderboard-container">
                <div class="leaderboard-header"><h3>Classificação Geral</h3><button id="add-friend-btn" class="add-friend-btn"><i class="fas fa-user-plus"></i> Adicionar</button></div>
                <ul id="leaderboard-list" class="leaderboard-list"><li class="leaderboard-item-placeholder">Carregando ranking...</li></ul>
            </section>
            <h2 class="section-title">Conquistas</h2>
            <section class="achievements-grid" id="achievements-grid">
                <div class="achievement-badge locked" data-id="1" data-tooltip="Complete sua primeira corrida."><div class="icon-wrapper"><i class="fas fa-running"></i></div><p class="label">Primeira Corrida</p></div>
                <div class="achievement-badge locked" data-id="2" data-tooltip="Você é um frequentador assíduo da academia."><div class="icon-wrapper"><i class="fas fa-dumbbell"></i></div><p class="label">Rato de Academia</p></div>
                <div class="achievement-badge locked" data-id="3" data-tooltip="Mantenha a sequência de treinos por 7 dias."><div class="icon-wrapper"><i class="fas fa-fire-alt"></i></div><p class="label">Em Chamas</p></div>
                <div class="achievement-badge locked" data-id="4" data-tooltip="Corra uma maratona completa (42km)."><div class="icon-wrapper"><i class="fas fa-mountain"></i></div><p class="label">Maratonista</p></div>
                <div class="achievement-badge locked" data-id="5" data-tooltip="Pedale 100km no total."><div class="icon-wrapper"><i class="fas fa-biking"></i></div><p class="label">Ciclista</p></div>
                <div class="achievement-badge locked" data-id="6" data-tooltip="Nade 10km no total."><div class="icon-wrapper"><i class="fas fa-swimmer"></i></div><p class="label">Nadador</p></div>
            </section>
        </div>
        
        <div id="add-friend-modal" class="modal-overlay hidden">
            <div class="modal-content">
                <button id="close-modal-btn" class="close-modal-btn">&times;</button>
                <h2>Adicionar Amigo</h2>
                <p class="modal-subtitle">Procure por um amigo pelo nickname.</p>
                <div class="search-friend-form"><input type="text" id="friend-search-input" placeholder="Digite o nickname"><button id="friend-search-btn"><i class="fas fa-search"></i></button></div>
                <h4 id="friend-results-title" class="friend-results-title">Sugestões</h4>
                <div id="friend-search-results" class="friend-search-results"></div>
            </div>
        </div>

        <div id="friend-requests-modal" class="modal-overlay hidden">
            <div class="modal-content">
                <button id="close-requests-modal-btn" class="close-modal-btn">&times;</button>
                <h2>Pedidos de Amizade</h2>
                <p class="modal-subtitle">Aceite ou recuse os pedidos pendentes.</p>
                <div id="friend-requests-list-modal" class="friend-search-results"></div>
            </div>
        </div>
        
        <footer class="footer-nav"> 
            <a href="home.php" class="nav-item"> <i class="fas fa-home"></i> <span>Início</span> </a> 
            <a href="progresso.php" class="nav-item special-item active"> <div class="icon-wrapper"><i class="fas fa-chart-line"></i></div> <span>Progresso</span> </a> 
            <a href="shop.html" class="nav-item"> <i class="fas fa-shopping-bag"></i> <span>Loja</span> </a> 
            <a href="config.php" class="nav-item"> <i class="fas fa-cog"></i> <span>Ajustes</span> </a> 
            <a href="perfil.php" class="nav-item"> <i class="fas fa-user-circle"></i> <span>Perfil</span> </a> 
        </footer>
    </div>
    <div id="overlay" class="overlay"></div>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const userData = <?php echo json_encode($responseData); ?>;
            
            const themeToggle = document.getElementById('theme-toggle');
            const body = document.body;
            const themeIcon = themeToggle.querySelector('i');
            const menuToggle = document.getElementById('menu-toggle');
            const sideMenu = document.getElementById('side-menu');
            const closeMenuBtn = document.getElementById('close-menu-btn');
            const overlay = document.getElementById('overlay');
            function openMenu() { sideMenu.classList.add('open'); overlay.classList.add('visible'); }
            function closeMenu() { sideMenu.classList.remove('open'); overlay.classList.remove('visible'); }
            menuToggle.addEventListener('click', openMenu);
            closeMenuBtn.addEventListener('click', closeMenu);
            overlay.addEventListener('click', closeMenu);
            const applyTheme = (theme) => {
                if (theme === 'dark') { body.classList.add('dark-theme'); themeIcon.classList.remove('fa-moon'); themeIcon.classList.add('fa-sun'); } 
                else { body.classList.remove('dark-theme'); themeIcon.classList.remove('fa-sun'); themeIcon.classList.add('fa-moon'); }
            };
            const savedTheme = localStorage.getItem('theme') || 'light';
            applyTheme(savedTheme);
            themeToggle.addEventListener('click', () => {
                const isDark = body.classList.contains('dark-theme');
                localStorage.setItem('theme', isDark ? 'light' : 'dark');
                applyTheme(isDark ? 'light' : 'dark');
            });

            const addFriendBtn = document.getElementById('add-friend-btn');
            const addFriendModal = document.getElementById('add-friend-modal');
            const closeModalBtn = document.getElementById('close-modal-btn');
            const friendSearchBtn = document.getElementById('friend-search-btn');
            const friendSearchInput = document.getElementById('friend-search-input');
            const friendSearchResults = document.getElementById('friend-search-results');
            const friendResultsTitle = document.getElementById('friend-results-title');
            
            const friendRequestsIcon = document.getElementById('friend-requests-icon');
            const friendRequestsBadge = document.getElementById('friend-requests-badge');
            const friendRequestsModal = document.getElementById('friend-requests-modal');
            const closeRequestsModalBtn = document.getElementById('close-requests-modal-btn');
            const friendRequestsListModal = document.getElementById('friend-requests-list-modal');

            function openAddFriendModal() { addFriendModal.classList.remove('hidden'); }
            function closeAddFriendModal() { addFriendModal.classList.add('hidden'); }
            addFriendBtn.addEventListener('click', openAddFriendModal);
            closeModalBtn.addEventListener('click', closeAddFriendModal);
            addFriendModal.addEventListener('click', (event) => { if (event.target === addFriendModal) closeAddFriendModal(); });

            function openRequestsModal() { friendRequestsModal.classList.remove('hidden'); }
            function closeRequestsModal() { friendRequestsModal.classList.add('hidden'); }
            friendRequestsIcon.addEventListener('click', openRequestsModal);
            closeRequestsModalBtn.addEventListener('click', closeRequestsModal);
            friendRequestsModal.addEventListener('click', (event) => { if (event.target === friendRequestsModal) closeRequestsModal(); });

            function updateNotificationBadge(count) {
                if (count > 0) {
                    friendRequestsBadge.textContent = count;
                    friendRequestsBadge.style.display = 'flex';
                } else {
                    friendRequestsBadge.style.display = 'none';
                }
            }

            function renderFriendRequestsInModal(requests) {
                if (!requests || requests.length === 0) {
                    friendRequestsListModal.innerHTML = '<p style="text-align:center; color: var(--text-secondary);">Nenhum pedido pendente.</p>';
                    return;
                }
                friendRequestsListModal.innerHTML = '';
                requests.forEach(req => {
                    const item = document.createElement('div');
                    item.className = 'request-item';
                    item.dataset.id = req.id;

                    const avatarHtml = req.photo_path
                        ? `<img src="${req.photo_path}" alt="Avatar">`
                        : `<div class="avatar-placeholder"><i class="fas fa-user"></i></div>`;

                    item.innerHTML = `
                        ${avatarHtml}
                        <span class="name">${req.fullName}</span>
                        <div class="request-actions">
                            <button class="accept-btn" data-id="${req.id}" title="Aceitar"><i class="fas fa-check"></i></button>
                            <button class="decline-btn" data-id="${req.id}" title="Recusar"><i class="fas fa-times"></i></button>
                        </div>`;
                    friendRequestsListModal.appendChild(item);
                });
            }

            friendRequestsListModal.addEventListener('click', async (event) => {
                const target = event.target.closest('button');
                if (target && (target.matches('.accept-btn') || target.matches('.decline-btn'))) {
                    const friendId = target.dataset.id;
                    const decision = target.matches('.accept-btn') ? 'accept' : 'decline';
                    const actionContainer = target.closest('.request-actions');
                    actionContainer.innerHTML = '...';
                    
                    try {
                        const response = await fetch('progresso.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ action: 'handle_request', friend_id: friendId, decision: decision })
                        });
                        const result = await response.json();
                        if (result.success) {
                            if(decision === 'accept') { 
                                window.location.reload(); 
                            } else {
                                target.closest('.request-item').remove();
                                const currentCount = parseInt(friendRequestsBadge.textContent) - 1;
                                updateNotificationBadge(currentCount);
                                 if (currentCount === 0) {
                                      friendRequestsListModal.innerHTML = '<p style="text-align:center; color: var(--text-secondary);">Nenhum pedido pendente.</p>';
                                 }
                            }
                        } else { throw new Error(result.error); }
                    } catch (error) {
                        console.error('Erro ao processar o pedido: ', error);
                        actionContainer.innerHTML = `<button class="accept-btn" data-id="${friendId}" title="Aceitar"><i class="fas fa-check"></i></button><button class="decline-btn" data-id="${friendId}" title="Recusar"><i class="fas fa-times"></i></button>`;
                    }
                }
            });

            async function searchForFriends() {
                const query = friendSearchInput.value.trim();
                if (query.length < 3) return;
                friendResultsTitle.textContent = 'Resultados da Busca';
                friendSearchResults.innerHTML = '<p style="text-align:center; color: var(--text-secondary);">Procurando...</p>';
                try {
                    const response = await fetch(`progresso.php?action=search&q=${encodeURIComponent(query)}`);
                    if (!response.ok) throw new Error('A resposta da rede não foi OK');
                    const results = await response.json();
                    renderSearchResults(results);
                } catch(error) {
                    friendSearchResults.innerHTML = '<p style="text-align:center; color: var(--text-secondary);">Ocorreu um erro.</p>';
                    console.error('Erro na busca: ', error);
                }
            }

            function renderSearchResults(results) {
                friendSearchResults.innerHTML = '';
                if (!results || results.length === 0) {
                    friendSearchResults.innerHTML = '<p style="text-align:center; color: var(--text-secondary);">Nenhum usuário encontrado.</p>';
                    return;
                }
                results.forEach(user => {
                    const resultItem = document.createElement('div');
                    resultItem.className = 'search-result-item';

                    const avatarHtml = user.photo_path
                        ? `<img src="${user.photo_path}" alt="Avatar">`
                        : `<div class="avatar-placeholder"><i class="fas fa-user"></i></div>`;

                    let buttonHtml = `<button class="add-friend-action-btn" data-id="${user.id}">Adicionar</button>`;
                    if (user.friendship_status === 'pending') {
                         buttonHtml = `<button class="add-friend-action-btn sent" data-id="${user.id}" disabled>Pendente</button>`;
                    } else if (user.friendship_status === 'accepted') {
                         buttonHtml = `<button class="add-friend-action-btn sent" data-id="${user.id}" disabled>Amigos</button>`;
                    }
                    resultItem.innerHTML = `
                        ${avatarHtml}
                        <div class="search-result-info">${user.fullName}</div>
                        ${buttonHtml}`;
                    friendSearchResults.appendChild(resultItem);
                });
            }

            friendSearchResults.addEventListener('click', async (event) => {
                if (event.target.classList.contains('add-friend-action-btn') && !event.target.disabled) {
                    const button = event.target;
                    const friendId = button.dataset.id;
                    button.textContent = 'Enviando...';
                    button.disabled = true;
                    try {
                        const response = await fetch('progresso.php', { 
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ action: 'add_friend', friend_id: friendId })
                        });
                        const result = await response.json();
                        if(result.success) {
                            button.textContent = 'Enviado';
                            button.classList.add('sent');
                        } else { throw new Error(result.error); }
                    } catch(error) {
                        button.textContent = 'Adicionar';
                        button.disabled = false;
                        console.error('Erro ao enviar pedido: ', error);
                    }
                }
            });
            
            function updateProfileSummary(d){document.getElementById('user-name').textContent=d.name;document.getElementById('user-level').textContent=`Nível ${d.level}`;const xn=d.xp_for_next_level,cx=d.current_xp,xp=(xn>0)?(cx/xn)*100:0;document.getElementById('xp-bar').style.width=`${xp}%`;document.getElementById('xp-text').textContent=`${cx} / ${xn} XP para o próximo nível`;}
            function updateStats(d){document.getElementById('stat-challenges').textContent=d.challenges;document.getElementById('stat-points').textContent=d.points.toLocaleString('pt-BR');document.getElementById('stat-streak').textContent=`${d.streak} Dias`;}
            function updateAchievements(ids){document.querySelectorAll('#achievements-grid .achievement-badge').forEach(b=>{const id=parseInt(b.dataset.id);b.classList.toggle('locked',!ids.includes(id));});}
            function updateWeeklyChart(d){const c=document.querySelectorAll('.chart-container .chart-bar'),m=Math.max(...d,1);c.forEach((b,i)=>{const v=d[i]||0;b.querySelector('.bar-value').textContent=`${v} XP`;b.style.height=`${(v/m)*100}%`;});}
            
            function updateFriendsLeaderboard(leaderboardData, currentUserId){
                const l=document.getElementById('leaderboard-list');
                l.innerHTML='';
                
                if(!leaderboardData || leaderboardData.length === 0){
                    l.innerHTML=`<li class="leaderboard-item-placeholder">Não foi possível carregar o ranking.</li>`;
                    return;
                }

                leaderboardData.forEach((f,i)=>{
                    const item=document.createElement('li');
                    const isCurrentUser = f.id == currentUserId;
                    
                    item.className = 'leaderboard-item';
                    if (isCurrentUser) item.classList.add('current-user');
                    if (i < 3) item.classList.add(`rank-${i+1}`);

                    let rankContent = '';
                    if (i === 0) {
                        rankContent = '<i class="fas fa-trophy rank-gold"></i>';
                    } else if (i === 1) {
                        rankContent = '<i class="fas fa-trophy rank-silver"></i>';
                    } else if (i === 2) {
                        rankContent = '<i class="fas fa-trophy rank-bronze"></i>';
                    } else {
                        rankContent = i + 1;
                    }

                    const total_xp = parseInt(f.total_xp) || 0;
                    const xp_text = total_xp.toLocaleString('pt-BR');

                    const avatarHtml = f.avatar_url
                        ? `<img src="${f.avatar_url}" alt="Avatar" class="leaderboard-avatar">`
                        : `<div class="avatar-placeholder"><i class="fas fa-user"></i></div>`;

                    item.innerHTML = `
                        <span class="leaderboard-rank">${rankContent}</span>
                        ${avatarHtml}
                        <div class="leaderboard-info">
                            <div class="name">${f.fullName} ${isCurrentUser ? '<span class="text-secondary">(Você)</span>' : ''}</div>
                            <div class="xp">Nível ${f.level}</div>
                        </div>
                        <span class="leaderboard-xp">${xp_text} XP</span>
                    `;
                    
                    l.appendChild(item);
                });

                if (leaderboardData.length === 1 && leaderboardData[0].id == currentUserId) {
                    const placeholder = document.createElement('li');
                    placeholder.className = 'leaderboard-item-placeholder';
                    placeholder.style.marginTop = '12px';
                    placeholder.textContent = 'Adicione amigos para começar a competir!';
                    l.appendChild(placeholder);
                }
            }
            
            updateProfileSummary(userData.profile);
            updateStats(userData.stats);
            updateAchievements(userData.achievements);
            updateWeeklyChart(userData.weekly_activity);
            updateFriendsLeaderboard(userData.friends_leaderboard, userData.current_user_id);
            
            updateNotificationBadge(userData.friend_requests.length);
            renderFriendRequestsInModal(userData.friend_requests);

            friendSearchBtn.addEventListener('click', searchForFriends);
            friendSearchInput.addEventListener('keyup', (event) => {
                if (event.key === 'Enter') { searchForFriends(); }
                else if (friendSearchInput.value.trim() === '') {
                    friendResultsTitle.textContent = 'Sugestões';
                    renderSearchResults(userData.friend_suggestions);
                }
            });
            renderSearchResults(userData.friend_suggestions);
        });
    </script>
</body>
</html>

