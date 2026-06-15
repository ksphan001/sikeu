<?php
namespace App\Controllers;

use App\Models\Kategori;
use App\Models\Kas;
use App\Core\Csrf;

class KategoriController extends BaseController {
    private $model;
    private $kasModel;

    public function __construct($twig) {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) { $this->redirect('/'); }
        $this->model = new Kategori();
        $this->kasModel = new Kas();
    }

    public function index() {
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit = 10;

        // Filter & Search
        $search = $_GET['q'] ?? '';
        $jenis = $_GET['jenis'] ?? '';
        $id_kas = $_GET['id_kas'] ?? '';

        $filters = [];
        if (!empty($jenis)) $filters['jenis_kategori'] = $jenis;
        if (!empty($id_kas)) $filters['id_kas'] = $id_kas;
        
        $totalItems = $this->model->countAll($search, $filters);
        
        // Build query string for pagination
        $queryParams = array_filter([
            'q' => $search,
            'jenis' => $jenis,
            'id_kas' => $id_kas
        ]);
        $urlPattern = '?page=(:num)';
        if (!empty($queryParams)) {
            $urlPattern .= '&' . http_build_query($queryParams);
        }

        $paginator = new \App\Core\Paginator($totalItems, $limit, $page, $urlPattern);
        
        $data = $this->model->paginate($paginator->getLimit(), $paginator->getOffset(), $search, $filters);
        $listKas = $this->kasModel->getAll();
        
        $editData = null;
        if (isset($_GET['edit'])) {
            $editData = $this->model->find($_GET['edit']);
        }

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/administrasi/kategori.twig', [
            'title' => 'Manajemen Kategori',
            'active_menu' => 'kategori',
            'list_kategori' => $data,
            'list_kas' => $listKas,
            'edit' => $editData,
            'flash' => $flash,
            'pagination' => $paginator->getPaginationData(),
            'filters' => [
                'q' => $search,
                'jenis' => $jenis,
                'id_kas' => $id_kas
            ]
        ]);
    }

    public function store() {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) { die("CSRF Error"); }

        if ($this->model->save($_POST)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Kategori berhasil disimpan.'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menyimpan data.'];
        }
        $this->redirect('/kategori');
    }
}