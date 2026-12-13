<?php

namespace Tests\Unit\AppBundle\Twig;

use AppBundle\Twig\HtmlExtension;
use Biz\Content\Type\PageContentType;
use Codeages\Biz\Framework\Context\Biz;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

class ContentModalTemplateTest extends TestCase
{
    /**
     * @dataProvider pageBodies
     */
    public function testPageBodyRemainsTextInsideBothEditors($body, $editor)
    {
        $this->assertEditorContent($this->renderModal([
            'id' => 1,
            'title' => 'Custom page',
            'body' => $body,
            'editor' => $editor,
        ]), $body);
    }

    public function pageBodies()
    {
        $bodies = [
            'embedded textarea and global styles' => '<textarea>Notes</textarea></div></div><style>html, body { overflow: hidden; } .modal-footer { display: none; }</style><div id="page-content">Page</div>',
            'uppercase closing tag' => '<textarea>Notes</TEXTAREA><style>.modal-content { position: fixed; }</style>',
            'HTML entities' => '<p>&lt;style&gt; &amp; &#60;textarea&#62; &#x3C;div&#x3E; "中文"</p>',
            'self-closing textarea' => '<textarea /><style>body { background: red; }</style>',
        ];

        $cases = [];
        foreach (['none', 'richeditor'] as $editor) {
            foreach ($bodies as $name => $body) {
                $cases[$editor.' '.$name] = [$body, $editor];
            }
        }

        return $cases;
    }

    public function testNewPageHasEmptyEditors()
    {
        $this->assertEditorContent($this->renderModal(), '');
    }

    private function assertEditorContent($html, $body)
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>');
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new \DOMXPath($document);

        $this->assertSame(2, $xpath->query('//textarea')->length);
        foreach (['richeditor-body-field', 'noneeditor-body-field'] as $id) {
            $fields = $xpath->query('//*[@id="content-form"]//textarea[@id="'.$id.'"]');
            $this->assertSame(1, $fields->length);
            $this->assertSame($body, $fields->item(0)->textContent);
        }

        $this->assertSame(0, $xpath->query('//style')->length);
        $this->assertSame(0, $xpath->query('//*[@id="page-content"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="content-form"]//input[@name="alias"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="content-form"]//select[@name="template"]')->length);
        $this->assertSame(1, $xpath->query('//div[@class="modal-content"]/div[@class="modal-footer"]/*[@id="content-save-btn"]')->length);
    }

    private function renderModal($content = null)
    {
        $loader = new ChainLoader([
            new ArrayLoader([
                'macro.html.twig' => '',
                'admin-v2/macro.html.twig' => '',
            ]),
            new FilesystemLoader(__DIR__.'/../../../../app/Resources/views'),
        ]);
        $twig = new Environment($loader, ['strict_variables' => true, 'autoescape' => 'html']);
        $twig->addExtension(new HtmlExtension(null, new Biz()));
        $twig->addFunction(new TwigFunction('setting', function () {
            return 1;
        }));
        foreach (['script', 'category_choices'] as $name) {
            $twig->addFunction(new TwigFunction($name, function () {
                return [];
            }));
        }
        foreach (['path', 'asset', 'asset_version', 'upload_token', 'csrf_token'] as $name) {
            $twig->addFunction(new TwigFunction($name, function ($value) {
                return $value;
            }));
        }
        foreach (['trans', 'tags_join'] as $name) {
            $twig->addFilter(new TwigFilter($name, function ($value) {
                return $value;
            }));
        }

        return $twig->render('admin-v2/operating/content/content-modal.html.twig', [
            'content' => $content,
            'type' => new PageContentType(),
            'app' => ['request' => Request::create('/')],
        ]);
    }
}
