<?php

namespace RSHDSDK\BaiDuSMS;

use Exception;

class BaiDuSMS
{
    /**
     * @var BaiDuAccount
     */
    protected $accessKeyConfig;

    /**
     * @param array $accessKeyConfig
     * @throws Exception
     */
    public function __construct($accessKeyConfig)
    {
        $this->accessKeyConfig = new BaiDuAccount($accessKeyConfig);
    }

    /**
     * @param string $telephone 手机号
     * @param string $signatureId 短信签名
     * @param string $templateId 短信模版id
     * @param array $templateParam 短信模版参数
     * @return bool
     * @throws Exception
     */
    public function send($telephone, $signatureId, $templateId, $templateParam = [])
    {
        if (empty($telephone)) {
            throw new Exception('电话号码不能为空');
        }

        if (empty($signatureId)) {
            throw new Exception('短信签名 id 不能为空');
        }

        $var['mobile'] = $telephone;

        if (!empty($templateParam)) {
            $var['contentVar'] = $templateParam;
        }

        $config = [
            'accessKey' => $this->accessKeyConfig->getAccessKey(),
            'secretAccessKey' => $this->accessKeyConfig->getSecretAccessKey(),
            'signatureId' => $signatureId,
        ];

        return (new BaiDu())->send($var, $templateId, $config);
    }
}