<?php
class UserModel {
    private $db;
    private $table = "users";

    public function __construct($databaseConnection) {
        $this->db = $databaseConnection;
    }

    public function getAllUsers() {
        $stmt = $this->db->query("SELECT * FROM {$this->table} ORDER BY id DESC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getUserProfile($id = 1) {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function createUser($name, $email, $password) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $this->db->prepare("INSERT INTO {$this->table} (name, email, password_hash) VALUES (:name, :email, :password)");
        return $stmt->execute([
            ':name'     => $name,
            ':email'    => $email,
            ':password' => $hash
        ]);
    }

    public function updateProfile($id, $name) {
        $stmt = $this->db->prepare("UPDATE {$this->table} SET name = :name, updated_at = NOW() WHERE id = :id");
        return $stmt->execute([
            ':id'   => $id,
            ':name' => $name
        ]);
    }

    public function findByEmail($email) {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE email = :email LIMIT 1");
        $stmt->execute([':email' => $email]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}