<?php
/**
 * MAISON CACCIOPPOLI - API PHP v4
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');

$dataFile = __DIR__ . '/../data/data.json';

function loadData() {
    global $dataFile;
    if (file_exists($dataFile)) {
        $content = file_get_contents($dataFile);
        return json_decode($content, true) ?: getDefaultData();
    }
    return getDefaultData();
}

function saveData($data) {
    global $dataFile;
    $dir = dirname($dataFile);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    file_put_contents($dataFile, json_encode($data, JSON_PRETTY_PRINT));
}

function getDefaultData() {
    return [
        'vittoria' => [
            'points' => 0,
            'streak' => 0,
            'maxStreak' => 0,
            'tasks' => [],
            'badges' => [],
            'sanctions' => [],
            'rewards' => [],
            'lastActive' => null
        ],
        'natale' => [
            'points' => 0,
            'streak' => 0,
            'maxStreak' => 0,
            'tasks' => [],
            'badges' => [],
            'sanctions' => [],
            'rewards' => [],
            'lastActive' => null
        ]
    ];
}

function calculateStreak($tasks) {
    $streak = 0;
    $today = date('Y-m-d');
    $checkDate = $today;
    
    for ($i = 0; $i < 365; $i++) {
        if (isset($tasks[$checkDate])) {
            $dayTasks = $tasks[$checkDate];
            $completed = 0;
            $total = 0;
            
            foreach ($dayTasks as $taskId => $value) {
                if (!in_array($taskId, ['retenue', 'devoir_oublie', 'materiel_oublie', 'note_negative'])) {
                    $total++;
                    if ($value === true) {
                        $completed++;
                    }
                }
            }
            
            if ($total > 0 && ($completed / $total) >= 0.8) {
                $streak++;
            } else {
                break;
            }
        } else if ($checkDate !== $today) {
            break;
        }
        
        $checkDate = date('Y-m-d', strtotime($checkDate . ' -1 day'));
    }
    
    return $streak;
}

function checkBadges($userData) {
    $badges = $userData['badges'] ?? [];
    $points = $userData['points'] ?? 0;
    $streak = $userData['streak'] ?? 0;
    
    if ($points >= 500 && !in_array('points_500', $badges)) $badges[] = 'points_500';
    if ($points >= 2500 && !in_array('points_2500', $badges)) $badges[] = 'points_2500';
    if ($points >= 5000 && !in_array('points_5000', $badges)) $badges[] = 'points_5000';
    
    if ($streak >= 5 && !in_array('streak_5', $badges)) $badges[] = 'streak_5';
    if ($streak >= 10 && !in_array('streak_10', $badges)) $badges[] = 'streak_10';
    
    $walkCount = 0;
    foreach ($userData['tasks'] ?? [] as $date => $tasks) {
        if (isset($tasks['walk_30']) && $tasks['walk_30']) $walkCount++;
        if (isset($tasks['walk_60']) && $tasks['walk_60']) $walkCount++;
    }
    if ($walkCount >= 10 && !in_array('dog_walker', $badges)) $badges[] = 'dog_walker';
    
    return $badges;
}

$action = $_GET['action'] ?? '';
$data = loadData();

switch ($action) {
    case 'getData':
        echo json_encode(['success' => true, 'data' => $data]);
        break;
        
    case 'setTask':
        $user = $_GET['user'] ?? '';
        $date = $_GET['date'] ?? date('Y-m-d');
        $taskId = $_GET['taskId'] ?? '';
        $completed = $_GET['completed'] === 'true';
        $points = intval($_GET['points'] ?? 0);
        
        if ($user && $taskId && isset($data[$user])) {
            if (!isset($data[$user]['tasks'][$date])) {
                $data[$user]['tasks'][$date] = [];
            }
            
            $wasCompleted = $data[$user]['tasks'][$date][$taskId] ?? false;
            $data[$user]['tasks'][$date][$taskId] = $completed;
            
            if ($completed && !$wasCompleted) {
                $data[$user]['points'] = ($data[$user]['points'] ?? 0) + $points;
            } else if (!$completed && $wasCompleted) {
                $data[$user]['points'] = ($data[$user]['points'] ?? 0) - $points;
            }
            
            $data[$user]['streak'] = calculateStreak($data[$user]['tasks']);
            $data[$user]['maxStreak'] = max($data[$user]['maxStreak'] ?? 0, $data[$user]['streak']);
            $data[$user]['badges'] = checkBadges($data[$user]);
            $data[$user]['lastActive'] = date('Y-m-d H:i:s');
            
            saveData($data);
            echo json_encode(['success' => true, 'data' => $data]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
        }
        break;
        
    case 'buyReward':
        $user = $_GET['user'] ?? '';
        $rewardId = $_GET['rewardId'] ?? '';
        $cost = intval($_GET['cost'] ?? 0);
        
        if ($user && $rewardId && isset($data[$user])) {
            if (($data[$user]['points'] ?? 0) >= $cost) {
                $data[$user]['points'] -= $cost;
                $data[$user]['rewards'][] = [
                    'id' => $rewardId,
                    'date' => date('Y-m-d H:i:s'),
                    'cost' => $cost
                ];
                saveData($data);
                echo json_encode(['success' => true, 'data' => $data]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Not enough points']);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
        }
        break;
        
    case 'setSanction':
        $user = $_GET['user'] ?? '';
        $sanctionId = $_GET['sanctionId'] ?? '';
        $active = $_GET['active'] === 'true';
        
        if ($user && $sanctionId && isset($data[$user])) {
            if (!isset($data[$user]['sanctions'])) {
                $data[$user]['sanctions'] = [];
            }
            
            if ($active && !in_array($sanctionId, $data[$user]['sanctions'])) {
                $data[$user]['sanctions'][] = $sanctionId;
            } else if (!$active) {
                $data[$user]['sanctions'] = array_values(array_filter(
                    $data[$user]['sanctions'],
                    function($s) use ($sanctionId) { return $s !== $sanctionId; }
                ));
            }
            
            saveData($data);
            echo json_encode(['success' => true, 'data' => $data]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'error' => 'Unknown action']);
}
?>
