<?php

namespace ApiBundle\Api\Resource\RealNameAgreement;

use ApiBundle\Api\Annotation\Access;
use ApiBundle\Api\ApiRequest;
use ApiBundle\Api\Resource\AbstractResource;
use Biz\User\RealNameAgreement as AgreementSettings;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class RealNameAgreement extends AbstractResource
{
    public function search(ApiRequest $request)
    {
        return AgreementSettings::normalize($this->getSettingService()->get('real_name_agreement', []));
    }

    /**
     * @Access(roles="ROLE_ADMIN,ROLE_SUPER_ADMIN")
     */
    public function add(ApiRequest $request)
    {
        $params = $request->request->all();
        if (!isset($params['enabled']) || !in_array($params['enabled'], [0, 1, '0', '1'], true)
            || (isset($params['title']) && !is_string($params['title']))
            || (isset($params['content']) && !is_string($params['content']))) {
            throw new BadRequestHttpException('exception.common_parameter_error');
        }

        $content = $this->biz['html_helper']->purify(isset($params['content']) ? $params['content'] : '');
        $text = html_entity_decode(strip_tags($content), ENT_QUOTES, 'UTF-8');
        $hasContent = preg_match('/[^\s\x{00a0}\x{200b}\x{feff}]/u', $text) || preg_match('/<(img|video|audio|iframe)\b/i', $content);
        if (1 === (int) $params['enabled'] && !$hasContent) {
            throw new BadRequestHttpException('admin.system.real_name_agreement.content_empty');
        }

        $agreement = AgreementSettings::normalize([
            'enabled' => (int) $params['enabled'],
            'title' => isset($params['title']) ? $params['title'] : '',
            'content' => $content,
        ]);
        $this->getSettingService()->set('real_name_agreement', $agreement);

        return true;
    }
}
