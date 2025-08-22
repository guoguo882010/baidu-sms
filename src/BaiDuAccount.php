<?php

namespace RSHDSDK\BaiDuSMS;

use Exception;

class BaiDuAccount
{
    /**
     * @var array
     */
    protected $config;

    /**
     * @param array $config
     * @throws Exception
     */
    public function __construct($config)
    {
        if (empty($config)) {
            throw new Exception('访问密钥ID(Access Key Id, 简称AK)和秘密访问密钥(Secret Access Key, 简称SK) 不能为空');
        }

        $accessKey = $config['accessKey'] ?? '';
        $secretAccessKey = $config['secretAccessKey'] ?? '';

        if (empty($accessKey)) {
            throw new Exception('访问密钥ID(Access Key Id, 简称AK) 不能为空');
        }

        if (empty($secretAccessKey)) {
            throw new Exception('秘密访问密钥(Secret Access Key, 简称SK) 不能为空');
        }


        $this->config = $config;
    }

    public function getAccessKey()
    {
        return $this->config['accessKey'] ?? '';
    }

    public function getSecretAccessKey()
    {
        return $this->config['secretAccessKey'] ?? '';
    }
}