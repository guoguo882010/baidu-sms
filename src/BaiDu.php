<?php

namespace RSHDSDK\BaiDuSMS;

use Exception;

/**
 * 百度短信接口
 * 参考文档 https://cloud.baidu.com/doc/SMS/s/lkijy5wvf
 */
class BaiDu
{
    const EXPIRATION_IN_SECONDS = 'expirationInSeconds';
    const HEADERS_TO_SIGN = 'headersToSign';
    const TIMESTAMP = 'timestamp';
    const DEFAULT_EXPIRATION_IN_SECONDS = 1800;
    const MIN_EXPIRATION_IN_SECONDS = 300;
    const MAX_EXPIRATION_IN_SECONDS = 129600;
    public static $PERCENT_ENCODED_STRINGS;

    const BCE_AUTH_VERSION = "bce-auth-v1";
    const BCE_PREFIX = 'x-bce-';

    //不指定headersToSign情况下，默认签名http头，包括：
    //    1.host
    //    2.content-length
    //    3.content-type
    //    4.content-md5
    public static $defaultHeadersToSign;

    //终端，默认为sms.bj.baidubce.com
    protected static $endPoint;
    //AK
    protected static $accessKey;
    //SK
    protected static $secretAccessKey;
    protected static $signatureId;//签名id

    protected $host = 'smsv3.bj.baidubce.com';                      //服务域名，默认北京 ；使用苏州需要开通；smsv3.su.baidubce.com
    protected $url = "/api/v3/sendsms";                            //短信的调用地址
    protected $version = 'bce-auth-v2';

    public function __construct()
    {
        self::$PERCENT_ENCODED_STRINGS = array();
        for ($i = 0; $i < 256; ++$i) {
            self::$PERCENT_ENCODED_STRINGS[$i] = sprintf("%%%02X", $i);
        }
        //a-z不编码
        foreach (range('a', 'z') as $ch) {
            self::$PERCENT_ENCODED_STRINGS[ord($ch)] = $ch;
        }
        //A-Z不编码
        foreach (range('A', 'Z') as $ch) {
            self::$PERCENT_ENCODED_STRINGS[ord($ch)] = $ch;
        }
        //0-9不编码
        foreach (range('0', '9') as $ch) {
            self::$PERCENT_ENCODED_STRINGS[ord($ch)] = $ch;
        }
        //以下4个字符不编码
        self::$PERCENT_ENCODED_STRINGS[ord('-')] = '-';
        self::$PERCENT_ENCODED_STRINGS[ord('.')] = '.';
        self::$PERCENT_ENCODED_STRINGS[ord('_')] = '_';
        self::$PERCENT_ENCODED_STRINGS[ord('~')] = '~';
        self::$defaultHeadersToSign = array(
            "host",
            "content-length",
            "content-type",
            "content-md5",
        );
    }

    //在uri编码中不能对'/'编码
    public static function urlEncodeExceptSlash($path)
    {
        return str_replace("%2F", "/", self::urlEncode($path));
    }

    /**
     * 使用编码数组编码
     *
     * @param $value
     *
     * @return string
     */
    public static function urlEncode($value)
    {
        $result = '';
        for ($i = 0; $i < strlen($value); ++$i) {
            $result .= self::$PERCENT_ENCODED_STRINGS[ord($value[$i])];
        }
        return $result;
    }

    /**
     * 生成标准化QueryString
     *
     * @param array $parameters
     *
     * @return string
     */
    public static function getCanonicalQueryString(array $parameters)
    {
        //没有参数，直接返回空串
        if (count($parameters) == 0) {
            return '';
        }
        $parameterStrings = array();
        foreach ($parameters as $k => $v) {
            //跳过Authorization字段
            if (strcasecmp('Authorization', $k) == 0) {
                continue;
            }
            if (!isset($k)) {
                throw new \InvalidArgumentException(
                    "parameter key should not be null"
                );
            }
            if (isset($v)) {
                //对于有值的，编码后放在=号两边
                $parameterStrings[] = self::urlEncode($k) . '=' . self::urlEncode((string)$v);
            } else {
                //对于没有值的，只将key编码后放在=号的左边，右边留空
                $parameterStrings[] = self::urlEncode($k) . '=';
            }
        }
        //按照字典序排序
        sort($parameterStrings);
        //使用'&'符号连接它们
        return implode('&', $parameterStrings);
    }

    //生成标准化uri
    public static function getCanonicalURIPath($path)
    {
        //空路径设置为'/'
        if (empty($path)) {
            return '/';
        } else {
            //所有的uri必须以'/'开头
            if ($path[0] == '/') {
                return self::urlEncodeExceptSlash($path);
            } else {
                return '/' . self::urlEncodeExceptSlash($path);
            }
        }
    }

    //生成标准化http请求头串
    public static function getCanonicalHeaders($headers)
    {
        //如果没有headers，则返回空串
        if (count($headers) == 0) {
            return '';
        }

        $headerStrings = array();
        foreach ($headers as $k => $v) {
            //跳过key为null的
            if ($k === null) {
                continue;
            }
            //如果value为null，则赋值为空串
            if ($v === null) {
                $v = '';
            }
            //trim后再encode，之后使用':'号连接起来
            $headerStrings[] = self::urlEncode(strtolower(trim($k))) . ':' . self::urlEncode(trim($v));
        }
        //字典序排序
        sort($headerStrings);

        //用'\n'把它们连接起来
        return implode("\n", $headerStrings);
    }

    public function sign(array $credentials, $httpMethod, $path, $headers, $params, $options = array())
    {
        //设定签名有效时间
        if (!isset($options[self::EXPIRATION_IN_SECONDS])) {
            //默认值1800秒
            $expirationInSeconds = self::DEFAULT_EXPIRATION_IN_SECONDS;
        } else {
            $expirationInSeconds = $options[self::EXPIRATION_IN_SECONDS];
        }

        //解析ak sk
        $accessKeyId = $credentials['ak'];
        $secretAccessKey = $credentials['sk'];

        //设定时间戳，注意：如果自行指定时间戳需要为UTC时间
        if (!isset($options[self::TIMESTAMP])) {
            //默认值当前时间
            $timestamp = new \DateTime();
        } else {
            $timestamp = $options[self::TIMESTAMP];
        }
        $timestamp->setTimezone(new \DateTimeZone("GMT"));

        //生成authString
        $authString = self::BCE_AUTH_VERSION . '/' . $accessKeyId . '/' . $timestamp->format("Y-m-d\TH:i:s\Z") . '/' . $expirationInSeconds;

        //使用sk和authString生成signKey
        $signingKey = hash_hmac('sha256', $authString, $secretAccessKey);

        //生成标准化URI
        $canonicalURI = self::getCanonicalURIPath($path);

        //生成标准化QueryString
        $canonicalQueryString = self::getCanonicalQueryString($params);

        //填充headersToSign，也就是指明哪些header参与签名
        $headersToSign = null;
        if (isset($options[self::HEADERS_TO_SIGN])) {
            $headersToSign = $options[self::HEADERS_TO_SIGN];
        }

        //生成标准化header
        $canonicalHeader = self::getCanonicalHeaders(
            self::getHeadersToSign($headers, $headersToSign)
        );

        //整理headersToSign，以';'号连接
        $signedHeaders = '';
        if ($headersToSign !== null) {
            $signedHeaders = strtolower(trim(implode(";", $headersToSign)));
        }

        //组成标准请求串
        $canonicalRequest = "$httpMethod\n$canonicalURI\n" . "$canonicalQueryString\n$canonicalHeader";
        //$canonicalRequest = "$httpMethod\n$canonicalURI\n\nhost:sms.bj.baidubce.com";
        //使用signKey和标准请求串完成签名
        $signature = hash_hmac('sha256', $canonicalRequest, $signingKey);

        //组成最终签名串
        $authorizationHeader = "$authString/$signedHeaders/$signature";

        return $authorizationHeader;
    }

    //根据headsToSign过滤应该参与签名的header
    public static function getHeadersToSign($headers, $headersToSign)
    {
        //value被trim后为空串的header不参与签名
        $filter_empty = function ($v) {
            return trim((string)$v) !== '';
        };
        $headers = array_filter($headers, $filter_empty);

        //处理headers的key：去掉前后的空白并转化成小写
        $trim_and_lower = function ($str) {
            return strtolower(trim($str));
        };
        $temp = array();
        $process_keys = function ($k, $v) use (&$temp, $trim_and_lower) {
            $temp[$trim_and_lower($k)] = $v;
        };
        array_map($process_keys, array_keys($headers), $headers);

        $headers = $temp;
        //取出headers的key以备用
        $header_keys = array_keys($headers);
        $filtered_keys = null;
        if ($headersToSign !== null) {
            //如果有headersToSign，则根据headersToSign过滤

            //预处理headersToSign：去掉前后的空白并转化成小写
            $headersToSign = array_map($trim_and_lower, $headersToSign);
            //只选取在headersToSign里面的header
            $filtered_keys = array_intersect_key($header_keys, $headersToSign);

        } else {
            //如果没有headersToSign，则根据默认规则来选取headers
            $filter_by_default = function ($k) {
                return self::isDefaultHeaderToSign($k);
            };
            $filtered_keys = array_filter($header_keys, $filter_by_default);
        }
        //返回需要参与签名的header
        return array_intersect_key($headers, array_flip($filtered_keys));
    }

    //检查header是不是默认参加签名的：
    //1.是host、content-type、content-md5、content-length之一
    //2.以x-bce开头
    public static function isDefaultHeaderToSign($header)
    {
        $header = strtolower(trim($header));
        if (in_array($header, self::$defaultHeadersToSign)) {
            return true;
        }
        return substr_compare($header, self::BCE_PREFIX, 0, strlen(self::BCE_PREFIX)) == 0;
    }


    /**
     * 发送短信
     *
     * @param $message_array //['mobile'=>'13333333333','contentVar'=>['name'=>'张三']]
     * @param $template_id
     * @param $config //短信配置 accessKey，secretAccessKey
     *
     * @return bool
     * @throws Exception
     */
    public function send($message_array, $template_id, $config)
    {
        if (empty($config)) {
            throw new Exception('配置文件不能为空');
        }

        if (empty($template_id)) {
            throw new Exception('模版id不能为空');
        }

        self::$endPoint = $this->host;
        self::$accessKey = isset($config['accessKey']) ? $config['accessKey'] : '';
        self::$secretAccessKey = isset($config['secretAccessKey']) ? $config['secretAccessKey'] : '';
        self::$signatureId = isset($config['signatureId']) ? $config['signatureId'] : '';

        $init_array = [
            "template"    => $template_id,//"sms-tmpl-gDcmqo64315",
            "signatureId" => self::$signatureId,//"sms-sign-LzUnEm94056"
        ];

        $message_array = array_merge($init_array, $message_array);

        //生成json格式
        $json_data = json_encode($message_array);

        //生成签名
        $credentials = array("ak" => self::$accessKey, "sk" => self::$secretAccessKey);
        $httpMethod = "POST";
        $path = "/api/v3/sendSms";
        $params = array();
        $timestamp = new \DateTime();
        $timestamp->setTimezone(new \DateTimeZone("GMT"));
        $datetime = $timestamp->format("Y-m-d\TH:i:s\Z");
        $datetime_gmt = $timestamp->format("D, d M Y H:i:s T");

        $headers = array("Host" => self::$endPoint);
        $str_sha256 = hash('sha256', $json_data);
        $headers['x-bce-content-sha256'] = $str_sha256;
        $headers['Content-Length'] = strlen($json_data);
        $headers['Content-Type'] = "application/json";
        $headers['x-bce-date'] = $datetime;
        $options = array(self::TIMESTAMP => $timestamp, self::HEADERS_TO_SIGN => array('host', 'x-bce-content-sha256',),);
        $ret = $this->sign($credentials, $httpMethod, $path, $headers, $params, $options);
        $headers_curl = [
            'Content-Type:application/json',
            'Host:' . self::$endPoint,
            'x-bce-date:' . $datetime,
            'Content-Length:' . strlen($json_data),
            'x-bce-content-sha256:' . $str_sha256,
            'Authorization:' . $ret,
            "Accept-Encoding: gzip,deflate",
            'User-Agent: Mozilla/5.0 (Windows; U; Windows NT 5.1; zh-CN; rv:1.9) Gecko/2008052906 Firefox/3.0',
            'Date:' . $datetime_gmt,
        ];

        $url = 'http://' . self::$endPoint . $path;
        $result = $this->sendCurl($url, $json_data, $headers_curl);

        if ($result['code'] != 1000) {
            throw new Exception($result['message']);
        }

        return true;
    }

    /**
     * curl请求
     * @param $url
     * @param $body
     * @param $headers
     *
     * @return mixed
     */
    protected function sendCurl($url, $body, $headers)
    {
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, FALSE);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_POST, 1);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        $result = curl_exec($curl);

        curl_close($curl);
        return json_decode($result, true);
    }
}