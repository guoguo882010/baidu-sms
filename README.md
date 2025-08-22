# 百度 发送短信

**安装**

```shell
composer require guoguo882010/baidu-sms
```

**使用**

```php
//百度账户 SK 和 AK
$config = [
    'accessKey'       => 'xxx',
    'secretAccessKey' => 'xxx',
];

$sms = new \RSHDSDK\BaiDuSMS\BaiDuSMS($config);

//没有参数可以不传
$param = [
    'name'=>'李先生',
    'date'=>'2024-01-01',
];

$sms->send('13333333333','短信签名id','短信模版id',$param);
```