<?php

namespace ApiBundle\Api\Resource\Certificate;

use ApiBundle\Api\Resource\Filter;
use AppBundle\Common\ArrayToolkit;

class CertificateRecordFilter extends Filter
{
    protected $publicFields = [
        'id', 'certificateId', 'certificateCode', 'user', 'target', 'status',
        'issueTime', 'expiryTime', 'createdTime', 'updatedTime',
        'certificate', 'image', 'qrcodeUrl',
    ];

    public function filter(&$data)
    {
        if (!$data || !is_array($data)) {
            return;
        }

        // 必须在父类时间过滤之前处理零值，避免未发生的时间变成 1970 年。
        foreach (['issueTime', 'expiryTime', 'createdTime', 'updatedTime'] as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            if (empty($data[$field])) {
                $data[$field] = null;
            } elseif (is_numeric($data[$field])) {
                $data[$field] = date('c', (int) $data[$field]);
            }
        }

        parent::filter($data);
    }

    protected function publicFields(&$data)
    {
        foreach (['id', 'certificateId'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = (int) $data[$field];
            }
        }

        if (isset($data['user'])) {
            $data['user'] = ArrayToolkit::parts($data['user'], ['id', 'nickname', 'truename']);
            $data['user']['id'] = (int) $data['user']['id'];
        }
        if (isset($data['target'])) {
            $data['target'] = ArrayToolkit::parts($data['target'], ['type', 'id', 'title']);
            $data['target']['id'] = (int) $data['target']['id'];
        }

        if (isset($data['certificate'])) {
            $data['certificate'] = ArrayToolkit::parts($data['certificate'], [
                'id', 'name', 'targetType', 'targetId', 'description', 'templateId',
                'code', 'status', 'expiryDay', 'autoIssue',
            ]);
            foreach (['id', 'targetId', 'templateId', 'expiryDay'] as $field) {
                $data['certificate'][$field] = (int) $data['certificate'][$field];
            }
            $data['certificate']['autoIssue'] = (bool) $data['certificate']['autoIssue'];
        }

        if (isset($data['image'])) {
            $data['image'] = ArrayToolkit::parts($data['image'], ['mimeType', 'encoding', 'data', 'fileName']);
        }
    }
}
