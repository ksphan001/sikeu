<?php
namespace App\Controllers;

use App\Models\User;
use App\Core\Csrf;

class UserController extends BaseController
{
    private $userModel;

    public function __construct($twig)
    {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/');
        }
        $this->userModel = new User();
    }

    public function index()
    {
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $limit = 10;

        $totalItems = $this->userModel->countAll();
        $paginator = new \App\Core\Paginator($totalItems, $limit, $page, "?page=(:num)");

        $users = $this->userModel->paginate($paginator->getLimit(), $paginator->getOffset());

        // Cek mode edit (jika ada parameter ?edit=ID)
        // Kita perlu handle URL pagination agar tetap mempertahankan parameter edit jika ada, 
        // tapi logic Paginator saat ini replace (?page=...). 
        // Idealnya Paginator lebih fleksibel, tapi untuk sekarang kita sederhana saja:
        // Saat klik edit, biasanya user ada di page tertentu. URL edit harus append page.
        // TAPI: form edit di halaman yang sama. 

        $editUser = null;
        if (isset($_GET['edit'])) {
            $editUser = $this->userModel->find($_GET['edit']);
        }

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/users/index.twig', [
            'title' => 'Manajemen Pengguna',
            'active_menu' => 'users',
            'users' => $users,
            'edit_user' => $editUser,
            'flash' => $flash,
            'pagination' => $paginator->getPaginationData()
        ]);
    }

    public function store()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Error");
        }

        $id = $_POST['id'] ?? null;

        if ($id) {
            // Update
            if ($this->userModel->update($id, $_POST)) {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Data pengguna diperbarui.'];
            }
        } else {
            // Create Baru
            // Validasi Password Wajib
            if (empty($_POST['password'])) {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Password wajib diisi untuk user baru.'];
            } else {
                if ($this->userModel->create($_POST)) {
                    $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Pengguna baru ditambahkan.'];
                }
            }
        }
        
        $page = $_POST['page'] ?? 1;
        $redirectUrl = ($page > 1) ? "/users?page=$page" : "/users";
        $this->redirect($redirectUrl);
    }



    // Hapus User (via POST/GET link khusus)
    public function delete($id)
    {
        // Proteksi: Tidak boleh hapus Admin Utama (ID 1)
        if ($id == 1) {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Admin Utama tidak dapat dihapus!'];
            $this->redirect('/users');
        }

        // Proteksi: Tidak boleh hapus diri sendiri (Self-Delete)
        // Opsional, tapi recommended agar tidak terhambat
        if ($id == $_SESSION['user_id']) {
             $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Anda tidak dapat menghapus akun yang sedang digunakan.'];
             $this->redirect('/users');
        }

        if ($this->userModel->delete($id)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'User berhasil dihapus.'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menghapus user.'];
        }
        $this->redirect('/users');
    }
}