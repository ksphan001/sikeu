<?php
namespace App\Controllers;

use App\Models\Template;
use App\Models\Kategori; // Butuh list kategori untuk dropdown
use App\Core\Csrf;

class TemplateController extends BaseController {
    private $model;
    private $kategoriModel;

    public function __construct($twig) {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) { $this->redirect('/'); }
        $this->model = new Template();
        $this->kategoriModel = new Kategori();
    }

    public function index() {
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit = 10;
        
        $filters = [];
        $user_role = $_SESSION['user_role'] ?? '';
        if ($user_role === 'keamanan') {
            $filters['id_kas'] = 2;
        }

        $totalItems = $this->model->countAll($filters);
        $paginator = new \App\Core\Paginator($totalItems, $limit, $page, "?page=(:num)");
        
        $data = $this->model->paginate($paginator->getLimit(), $paginator->getOffset(), $filters);
        $listKategori = $this->kategoriModel->getAll();
        
        if ($user_role === 'keamanan') {
            $listKategori = array_values(array_filter($listKategori, function($c) { return $c['id_kas'] == 2; }));
        }

        $editData = null;
        if (isset($_GET['edit'])) {
            $editData = $this->model->find($_GET['edit']);
            if ($user_role === 'keamanan' && $editData) {
                // Ensure editData belongs to id_kas = 2
                $checkKat = $this->kategoriModel->find($editData['id_kategori']);
                if ($checkKat && $checkKat['id_kas'] != 2) {
                    $editData = null;
                }
            }
        }

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        $title = ($user_role === 'keamanan') ? 'Template Transaksi Keamanan' : 'Template Transaksi';
        $active_menu = ($user_role === 'keamanan') ? 'template_keamanan' : 'template';

        echo $this->twig->render('pages/administrasi/template.twig', [
            'title' => $title,
            'active_menu' => $active_menu,
            'templates' => $data,
            'list_kategori' => $listKategori,
            'edit' => $editData,
            'flash' => $flash,
            'pagination' => $paginator->getPaginationData()
        ]);
    }

    public function store() {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) { die("CSRF Error"); }

        $user_role = $_SESSION['user_role'] ?? '';
        
        // Enforce validation for keamanan
        if ($user_role === 'keamanan') {
            $kategoriId = $_POST['id_kategori'] ?? '';
            $checkKat = $this->kategoriModel->find($kategoriId);
            if (!$checkKat || $checkKat['id_kas'] != 2) {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Kategori template tidak valid untuk Keamanan.'];
                $this->redirect('/template');
                return;
            }
            // If editing, also verify that the template itself belongs to id_kas = 2
            $id = $_POST['id'] ?? '';
            if (!empty($id)) {
                $oldTemplate = $this->model->find($id);
                if ($oldTemplate) {
                    $oldKat = $this->kategoriModel->find($oldTemplate['id_kategori']);
                    if (!$oldKat || $oldKat['id_kas'] != 2) {
                        $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Anda tidak memiliki hak untuk mengubah template ini.'];
                        $this->redirect('/template');
                        return;
                    }
                }
            }
        }

        if ($this->model->save($_POST)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Template berhasil disimpan.'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menyimpan template.'];
        }
        $this->redirect('/template');
    }

    public function delete($id) {
        $user_role = $_SESSION['user_role'] ?? '';
        if ($user_role === 'keamanan') {
            $oldTemplate = $this->model->find($id);
            if ($oldTemplate) {
                $oldKat = $this->kategoriModel->find($oldTemplate['id_kategori']);
                if (!$oldKat || $oldKat['id_kas'] != 2) {
                    $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Anda tidak memiliki hak untuk menghapus template ini.'];
                    $this->redirect('/template');
                    return;
                }
            }
        }

        if ($this->model->delete($id)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Template dihapus.'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menghapus.'];
        }
        $this->redirect('/template');
    }
}