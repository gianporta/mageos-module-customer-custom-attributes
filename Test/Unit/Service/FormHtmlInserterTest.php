<?php
/**
 * Copyright (c) Yuriy Boyko <info@yuriy-boyko.com>
 * Licensed under the Open Software License version 3.0
 */
declare(strict_types=1);

namespace MageOS\CustomerCustomAttributes\Test\Unit\Service;

use MageOS\CustomerCustomAttributes\Service\FormHtmlInserter;
use PHPUnit\Framework\TestCase;

class FormHtmlInserterTest extends TestCase
{
    private const FIELDS = '<fieldset class="mageos">F</fieldset>';

    public function testBeforeTheFirstActionsToolbar(): void
    {
        $html = '<form><fieldset>A</fieldset><div class="actions-toolbar">B</div><div class="actions-toolbar">C</div></form>';
        self::assertSame(
            '<form><fieldset>A</fieldset>' . self::FIELDS . '<div class="actions-toolbar">B</div><div class="actions-toolbar">C</div></form>',
            (new FormHtmlInserter())->beforeButtons($html, self::FIELDS)
        );
    }

    public function testToolbarWithMoreClassesAndAttributes(): void
    {
        $html = '<form>A<div id="x" class="primary actions-toolbar extra">B</div></form>';
        self::assertSame(
            '<form>A' . self::FIELDS . '<div id="x" class="primary actions-toolbar extra">B</div></form>',
            (new FormHtmlInserter())->beforeButtons($html, self::FIELDS)
        );
    }

    public function testSimilarClassIsNotTheToolbar(): void
    {
        $html = '<form>A<div class="actions-toolbar-like">B</div></form>';
        self::assertSame(
            '<form>A<div class="actions-toolbar-like">B</div>' . self::FIELDS . '</form>',
            (new FormHtmlInserter())->beforeButtons($html, self::FIELDS)
        );
    }

    public function testBeforeTheEndOfTheFormWithoutToolbar(): void
    {
        self::assertSame(
            '<form>A' . self::FIELDS . '</FORM>',
            (new FormHtmlInserter())->beforeButtons('<form>A</FORM>', self::FIELDS)
        );
    }

    public function testAtTheEndWithoutForm(): void
    {
        self::assertSame('A' . self::FIELDS, (new FormHtmlInserter())->beforeButtons('A', self::FIELDS));
    }

    public function testNoFieldsLeavesTheHtml(): void
    {
        self::assertSame('<form>A</form>', (new FormHtmlInserter())->beforeButtons('<form>A</form>', ''));
    }
}
