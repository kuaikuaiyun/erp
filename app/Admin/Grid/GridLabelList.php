<?php

namespace App\Admin\Grid;

class GridLabelList
{
    public static function render(array $labels, string $title, string $empty): string
    {
        if ($labels === []) {
            return '<span class="text-muted">'.e($empty).'</span>';
        }

        $html = '<span class="erp-account-tags" data-account-tags="'
            .e(json_encode($labels, JSON_UNESCAPED_UNICODE)).'" data-tag-title="'.e($title).'">';
        foreach (array_slice($labels, 0, 2) as $label) {
            $html .= '<button type="button" class="erp-account-tag" title="'.e($label).'">'.e($label).'</button>';
        }

        if (count($labels) > 2) {
            $html .= '<button type="button" class="erp-account-more">＋'.(count($labels) - 2).'</button>';
        }

        return $html.'</span>';
    }
}
