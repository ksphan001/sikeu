<?php
namespace App\Core;

class Paginator {
    private $totalItems;
    private $itemsPerPage;
    private $currentPage;
    private $urlPattern;
    private $totalPages;

    public function __construct($totalItems, $itemsPerPage, $currentPage, $urlPattern = '?page=(:num)') {
        $this->totalItems = $totalItems;
        $this->itemsPerPage = $itemsPerPage;
        $this->currentPage = (int) $currentPage > 0 ? (int) $currentPage : 1;
        $this->urlPattern = $urlPattern;
        
        $this->totalPages = ceil($this->totalItems / $this->itemsPerPage);
        
        // Ensure current page isn't out of bounds
        if ($this->currentPage > $this->totalPages && $this->totalPages > 0) {
            $this->currentPage = $this->totalPages;
        }
    }

    public function getLimit() {
        return $this->itemsPerPage;
    }

    public function getOffset() {
        return ($this->currentPage - 1) * $this->itemsPerPage;
    }

    public function getPaginationData() {
        if ($this->totalPages <= 1) {
            return null; // No pagination needed
        }

        $pages = [];
        $range = 2; // Show 2 pages around current page (e.g., 1 ... 4 5 [6] 7 8 ... 10)

        for ($i = 1; $i <= $this->totalPages; $i++) {
            if ($i == 1 || $i == $this->totalPages || ($i >= $this->currentPage - $range && $i <= $this->currentPage + $range)) {
                $pages[] = [
                    'num' => $i,
                    'url' => $this->getPageUrl($i),
                    'is_current' => $i == $this->currentPage
                ];
            } elseif (
                ($i == $this->currentPage - $range - 1) || 
                ($i == $this->currentPage + $range + 1)
            ) {
                $pages[] = ['num' => '...', 'url' => '#', 'is_current' => false, 'is_dots' => true];
            }
        }

        return [
            'current_page' => $this->currentPage,
            'total_pages' => $this->totalPages,
            'prev_url' => $this->currentPage > 1 ? $this->getPageUrl($this->currentPage - 1) : null,
            'next_url' => $this->currentPage < $this->totalPages ? $this->getPageUrl($this->currentPage + 1) : null,
            'pages' => $pages,
            'start_item' => ($this->currentPage - 1) * $this->itemsPerPage + 1,
            'end_item' => min($this->currentPage * $this->itemsPerPage, $this->totalItems),
            'total_items' => $this->totalItems
        ];
    }

    private function getPageUrl($pageNum) {
        return str_replace('(:num)', $pageNum, $this->urlPattern);
    }
}
