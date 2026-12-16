<?php
require_once __DIR__ . '/../config/Database.php';
class ProfileController {
    private PDO $db;
    public function __construct() { $this->db = (new Database())->getConnection(); }
    public function handleRequest(): void {
        if (session_status() === PHP_SESSION_NONE) session_start();
        header('Content-Type: application/json; charset=utf-8');
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) { http_response_code(401); echo json_encode(['success'=>false,'message'=>'Unauthorized']); return; }
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $u = $this->db->prepare('SELECT id, name, email, role FROM users WHERE id = :id LIMIT 1'); $u->execute([':id'=>$uid]); $user = $u->fetch(PDO::FETCH_ASSOC) ?: [];
            $p = $this->db->prepare('SELECT bio, goal, skill_level, available_time, avatar_path, public_achievements, reminders_enabled, onboarding_completed FROM profiles WHERE user_id = :id LIMIT 1'); $p->execute([':id'=>$uid]); $prof = $p->fetch(PDO::FETCH_ASSOC) ?: [];
            $i = $this->db->prepare('SELECT interest_key FROM user_interests WHERE user_id = :id'); $i->execute([':id'=>$uid]); $ints = $i->fetchAll(PDO::FETCH_COLUMN) ?: [];
            $x = $this->db->prepare('SELECT COALESCE(SUM(xp_amount),0) FROM xp_transactions WHERE user_id = :id'); $x->execute([':id'=>$uid]); $xp = (int)$x->fetchColumn();
            echo json_encode(['success'=>true,'profile'=>['name'=>$user['name']??'','email'=>$user['email']??'','bio'=>$prof['bio']??'','goal'=>$prof['goal']??'','skillLevel'=>$prof['skill_level']??'','availableTime'=>$prof['available_time']??'20-30 minutes per day','interests'=>$ints,'onboardingDone'=>(bool)($prof['onboarding_completed']??false),'publicAchievements'=>(bool)($prof['public_achievements']??false),'reminders'=>isset($prof['reminders_enabled'])?(bool)$prof['reminders_enabled']:true,'xp'=>$xp]]);
            return;
        }
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        if (!empty($in['name'])) { $this->db->prepare('UPDATE users SET name = :n WHERE id = :id')->execute([':n'=>trim($in['name']),':id'=>$uid]); $_SESSION['user_name'] = trim($in['name']); }
        $st = $this->db->prepare('INSERT INTO profiles (user_id, bio, goal, skill_level, available_time, public_achievements, reminders_enabled, onboarding_completed) VALUES (:id,:b,:g,:sl,:t,:pa,:re,:ob) ON DUPLICATE KEY UPDATE bio=COALESCE(:b2,bio), goal=COALESCE(:g2,goal), skill_level=COALESCE(:sl2,skill_level), available_time=COALESCE(:t2,available_time), public_achievements=COALESCE(:pa2,public_achievements), reminders_enabled=COALESCE(:re2,reminders_enabled), onboarding_completed=COALESCE(:ob2,onboarding_completed)');
        $b = array_key_exists('bio',$in)?trim((string)$in['bio']):null; $g = array_key_exists('goal',$in)?trim((string)$in['goal']):null; $sl = array_key_exists('skillLevel',$in)?trim((string)$in['skillLevel']):null; $t = array_key_exists('availableTime',$in)?trim((string)$in['availableTime']):null;
        $pa = array_key_exists('publicAchievements',$in)?($in['publicAchievements']?1:0):null; $re = array_key_exists('reminders',$in)?($in['reminders']?1:0):null; $ob = array_key_exists('onboardingDone',$in)?($in['onboardingDone']?1:0):null;
        $st->execute([':id'=>$uid,':b'=>$b??'',':g'=>$g??'',':sl'=>$sl??'',':t'=>$t??'20-30 minutes per day',':pa'=>$pa??0,':re'=>$re??1,':ob'=>$ob??0,':b2'=>$b,':g2'=>$g,':sl2'=>$sl,':t2'=>$t,':pa2'=>$pa,':re2'=>$re,':ob2'=>$ob]);
        if (isset($in['interests']) && is_array($in['interests'])) { $this->db->prepare('DELETE FROM user_interests WHERE user_id = :id')->execute([':id'=>$uid]); $ins = $this->db->prepare('INSERT IGNORE INTO user_interests (user_id, interest_key) VALUES (:id, :k)'); foreach ($in['interests'] as $k) { $k = trim((string)$k); if ($k !== '') $ins->execute([':id'=>$uid,':k'=>$k]); } }
        echo json_encode(['success'=>true]);
    }
}
