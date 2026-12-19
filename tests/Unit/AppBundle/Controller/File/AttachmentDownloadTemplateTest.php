<?php

namespace Tests\Unit\AppBundle\Controller\File;

use PHPUnit\Framework\TestCase;

class AttachmentDownloadTemplateTest extends TestCase
{
    /**
     * @dataProvider downloadCases
     */
    public function testGroupMembersSeeDownloadAndNonMembersSeeJoinHint($targetType, $userId, $member, $expected)
    {
        $twig = new \Twig_Environment(new \Twig_Loader_Filesystem(dirname(__DIR__, 5).'/app/Resources/views'));
        foreach (['asset', 'path', 'data'] as $name) {
            $twig->addFunction(new \Twig_SimpleFunction($name, function ($key) {
                return $key;
            }));
        }
        $twig->addFilter(new \Twig_SimpleFilter('trans', function ($key) {
            return $key;
        }));
        $html = $twig->render('attachment/item.html.twig', [
            'app' => ['user' => ['id' => $userId]],
            'targetType' => $targetType, 'is_groupmember' => $member,
            'attachment' => ['id' => 19, 'file' => ['type' => 'document', 'ext' => 'pdf', 'filename' => 'notes.pdf', 'convertStatus' => 'success']],
        ]);
        $this->assertContains('notes.pdf', $html);
        $this->assertContains($expected, $html);
        if ('attachments.download.join_group_hint' === $expected) {
            $this->assertNotContains('attachment-download', $html);
            $this->assertNotContains('attachment-preview', $html);
        } elseif (!$userId) {
            $this->assertSame(2, substr_count($html, 'login_ajax'));
            $this->assertNotContains('attachment_preview', $html);
        } else {
            $this->assertContains('attachment_preview', $html);
            $this->assertNotContains('attachments.download.join_group_hint', $html);
        }
    }

    public function downloadCases()
    {
        return [
            ['group.thread', 7, 0, 'attachments.download.join_group_hint'],
            ['group.thread.post', 7, 0, 'attachments.download.join_group_hint'],
            ['group.thread', 7, 1, 'attachment_download'],
            ['group.thread.post', 7, 2, 'attachment_download'],
            ['group.thread.post', 7, 3, 'attachment_download'],
            ['article', 0, 0, 'login_ajax'],
            ['group.thread', 0, 0, 'login_ajax'],
            ['classroom.thread', 7, 0, 'attachment_download'],
        ];
    }
}
