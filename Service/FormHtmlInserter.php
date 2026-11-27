<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Service;

/**
 * Puts extra fields into the HTML of a storefront form whose template has no place for child blocks (the Luma Add/Edit
 * Address form): before the form's buttons (the first `actions-toolbar`), else before the end of the form, else at the end.
 */
class FormHtmlInserter
{
    public function beforeButtons(string $html, string $fields): string
    {
        if ($fields === '') {
            return $html;
        }
        if (preg_match('/<div\b[^>]*\bclass="[^"]*(?<![\w-])actions-toolbar(?![\w-])/', $html, $match, PREG_OFFSET_CAPTURE) === 1) {
            return $this->insertAt($html, $fields, (int) $match[0][1]);
        }
        $position = strripos($html, '</form>');
        return $position === false ? $html . $fields : $this->insertAt($html, $fields, $position);
    }

    private function insertAt(string $html, string $fields, int $position): string
    {
        return substr($html, 0, $position) . $fields . substr($html, $position);
    }
}
