<?php

namespace Biz\InfoSecurity\Service;

interface MobileMaskService
{
    public function canViewMobile();

    public function maskMobile($mobile);

    public function encryptMobile($mobile);

    public function decryptMobile($encryptedMobile);
}
