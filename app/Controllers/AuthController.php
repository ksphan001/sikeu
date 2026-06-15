<?php
namespace App\Controllers;

use App\Models\User;
use App\Core\Csrf;
use App\Core\Url;

class AuthController extends BaseController {

    // Menampilkan Halaman Login
    public function login() {
        // Jika sudah login, lempar ke dashboard
        if (isset($_SESSION['user_id'])) {
            return $this->redirect('/dashboard');
        }

        // Ambil pesan error dari session (flash message)
        $error = $_SESSION['error'] ?? null;
        unset($_SESSION['error']); // Hapus setelah ditampilkan

        echo $this->twig->render('pages/login.twig', [
            'title' => 'Login System',
            'error' => $error
        ]);
    }

    // Memproses Data Login (POST)
    public function processLogin() {
        // 1. Cek CSRF Token
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("Keamanan Invalid (CSRF Token Mismatch). Silakan refresh halaman.");
        }

        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';

        // 2. Panggil Model User
        $userModel = new User();
        $user = $userModel->findByUsername($username);

        // 3. Verifikasi Password
        if ($user && password_verify($password, $user['password'])) {
            // Login Sukses
            session_regenerate_id(true); // Mencegah Session Fixation
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
            $_SESSION['user_role'] = $user['role'] ?? 'bendahara';

            return $this->redirect('/dashboard');
        } else {
            // Login Gagal
            $_SESSION['error'] = "Username atau Password salah!";
            return $this->redirect('/');
        }
    }

    // Logout
    public function logout() {
        session_destroy();
        return $this->redirect('/');
    }
}