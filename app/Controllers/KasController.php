<?php
namespace App\Controllers;

use App\Models\Kas;
use App\Core\Csrf;

class KasController extends BaseController
{
    private $model;

    public function __construct($twig)
    {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/');
        }
        $this->model = new Kas();
    }

    public function index()
    {
        $data = $this->model->getAll();

        $editData = null;
        if (isset($_GET['edit'])) {
            $editData = $this->model->find($_GET['edit']);
        }

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/administrasi/kas.twig', [
            'title' => 'Manajemen Kas',
            'active_menu' => 'kas', // Nanti update sidebar
            'list_kas' => $data,
            'edit' => $editData,
            'flash' => $flash
        ]);
    }

    public function store()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Error");
        }

        if ($this->model->save($_POST)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Data Kas berhasil disimpan.'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menyimpan data.'];
        }
        $this->redirect('/kas');
    }

    public function delete($id)
    {
        if ($this->model->delete($id)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Akun Kas berhasil dihapus.'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menghapus kas. Akun yang memiliki transaksi tidak dapat dihapus.'];
        }
        $this->redirect('/kas');
    }
}