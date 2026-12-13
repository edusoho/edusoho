<?php

namespace AppBundle\Common;

class ConvertIpToolkit
{
    public static function convertIps(array $array)
    {
        $result = array();
        foreach ($array as $key => $value) {
            $location = static::convertIp($value['ip']);
            if ('N/A' == $location) {
                $location = '未知区域';
            }

            $value['location'] = $location;
            $result[$key] = $value;
        }

        return $result;
    }

    public static function convertIp($ip)
    {
        try {
            return ip2region($ip);
        } catch (\Exception $e) {
            return 'N/A';
        }
    }

}
