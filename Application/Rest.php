<?php
/**
 * Rest.php
 *
 * @category RIA (Rich Internet Application) / SPA (Single-page Application)  PHPRole extend (Backend RESTfull)
 * @author Андрей Новиков <andrey (at) novikov (dot) be>
 * @data 07/07/2016
 * @status beta
 * @version 0.1.2
 * @revision $Id: Rest.php 0004 2017-07-24 23:44:01Z $
 *
 */
namespace Application;

#[\AllowDynamicProperties]
class Rest extends \Application\Request
{
    // Контейнер сообщений об ошибках
    public $error = [];

    protected $owner = null;
    protected $COOKIE = null;

    /**
     * Конструктор
     *
     * @param array|\Application\Request $config данные из файла конфигурации или class
     * @param array|null $header внешний заголовок
     */
    public function __construct($params, ?array $header = null)
    {
        if (is_array($params)) {
            parent::__construct($params, $header);
        } else {
            $this->owner = $params;
            foreach (['cfg','uri','header','params','acl'] as $property)
                if (property_exists($params, $property)) unset($this->{$property});
        }
    }

    /**
     * Получаем значение параменных в запросе
     *
     */
    protected function initParams()
    {
        $type = $_SERVER['CONTENT_TYPE'] ?? '';
        if (strpos($type, 'multipart/form-data') !== FALSE) {
            $params = $_POST;
        } else if (strpos($type, 'json') !== FALSE) {
            $params = json_decode((string) $this->RAWRequet(), true);
            if (!is_array($params)) $params = [];
        } else {
            $params = [];
            mb_parse_str((string) $this->RAWRequet(), $params);
        }

        $this->params = new \Application\Jsonb($params, ['owner'=> $this, 'assoc'=>true, 'mode'=>\Application\Jsonb::JSON_ALWAYS]);
    }

    /**
     * @param \Application\Jsonb $a
     * @param $exception
     * @return array
     */
    public function excludeEmpty(\Application\Jsonb $a, array $exception = []):array
    {
        if (boolval($exception)) {
            $p = $this->params;
            $exception = array_intersect($exception, array_keys($p()));
            return array_filter($a(), function ($v, $k) use ($exception) {
                $p = \Application\Parameter::ize($v, \PDO::NULL_EMPTY_STRING);
                return !is_null($p) && $p !== '' || in_array($k, $exception);
            }, \ARRAY_FILTER_USE_BOTH);
        }
        return $a(true);
    }

    /**
     * @function getParams
     * Получаем массив Поле-Значение REST action
     *
     * @param array $field
     * @param object \Application\Jsonb $model
     * @param object \Application\Jsonb $method
     * @param object \Application\Jsonb $p
     * @return array
     */
    protected function params4rest(array $fields, $model, $method, ?\Application\Jsonb $p=null): array
    {
        $result = [];
        $params = is_null($p) ? $this->params : $p;
        if (count($fields)) {
            foreach ($fields as $k => $v) {
                if (is_array($v['name'])) {
                    // раньше здесь перезаписывалась переменная цикла $fields и в неё дописывался мусор
                    foreach ($v['name'] as $k1) {
                        $value = $params->{$k1};
                        if ((is_null($value) || $value === '') && isset($v['default'])) {
                            $value = ($v['default'] instanceof \Closure) ? call_user_func_array($v['default']->bindTo($this), $this->arguments($v['default'], $model, $method)) : $v['default'];
                        }

                        $opt = ['name'=>$k1];
                        if (isset($v['alias'])) {
                            $opt['alias'] = preg_replace('/\(.*\)/U', $k1, $v['alias']);
                            $result[$opt['alias']] = $value;
                        } else {
                            $result[$k1] = $value;
                        }
                    }
                } else{
                    $value = $params->{$v['name']};
                    if ((is_null($value) || $value === '') && isset($v['default'])) {
                        $value = ($v['default'] instanceof \Closure) ? call_user_func_array($v['default']->bindTo($this), $this->arguments($v['default'],$model, $method)) : $v['default'];
                    }
                    $result[(isset($v['alias']) ? $v['alias'] : $v['name'])] = $value;
                }
            }
        }

        return $result;
    }

    /**
     * @function model
     *
     * @param array $cfg
     * @param ?array $params
     * @param string $REQUEST_METHOD
     * @return mixed
     */
    public function model(array $cfg=[], $params=null, ?string $REQUEST_METHOD=null)
    {
        $REQUEST_METHOD = strtolower($REQUEST_METHOD ?? $_SERVER['REQUEST_METHOD']);
        $model = new \Application\Jsonb($cfg, ['owner'=> $this, 'assoc'=>true, 'mode'=>\Application\Jsonb::JSON_ALWAYS]);
        $result = new \Application\Jsonb(['result'=> 'error', 'message' => 'Methods handler not defined!']);

        if ( $method = $model->get($REQUEST_METHOD) ) { // property_exists
            if ($model->groups && !$this->isAllow($model)) {
                $result->message = 'Отказано в доступе / Permission denied';
            } else {
                $method = new \Application\Jsonb($method, ['owner'=> $this, 'assoc'=>true, 'mode'=>\Application\Jsonb::JSON_ALWAYS]);
                if (!($method->action instanceof \Closure)) {
                    $result->message = "action[" . (is_scalar($method->action) ? $method->action : gettype($method->action)) . "] not supported";
                } else {
                    if (is_null($params)) {
                        $arg = $this->arguments($method->action, $model, $method);
                    } elseif (is_array($params)) {
                        $this->params->merge($params);
                        $arg = $this->arguments($method->action, $model, $method);
                    } else {
                        $arg = $this->arguments($method->action, $model, $method, $params);
                    }

                    if (count($this->error)) {
                        $result->message = $this->error;
                    } else {
                        $result = call_user_func_array($method->action->bindTo($this), $arg);
                        // модель вернула null — раньше это давало пустой ответ без json
                        if ($result === null) $result = ['result' => 'ok', 'data' => []];
                    }
                }
            }
        }

        return $result;
    }

    /**
     * @function dispatcher
     * Диспетчер REST запросов [GET| PUT| POST| DELETE]
     *
     * @param array $opt
     * @return mixed
     */
    public function run(array $opt=[])
    {
        $result = new \Application\Jsonb(['result'=> 'error', 'message' => 'Methods handler not defined!']);
        try {
            if (isset($opt['route']) && $opt['route'] instanceof \Closure) {
                // array_values: строковые ключи в PHP 8 стали бы именованными аргументами
                $result = call_user_func_array($opt['route']->bindTo($this), isset($opt['params']) && is_array($opt['params']) ? array_values($opt['params']) : []);
            }
        } catch (\Throwable $e) {
            // без обработки клиент получал текст фатальной ошибки со стеком (утечка путей и кода)
            error_log(get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            $result = ['result' => 'error', 'code' => 500, 'message' => $e->getMessage()];
        }

        return $this->response('json', $result);
    }

    /**
     * @function isAllow
     * Check acl allow
     *
     * @param string $field
     * @return bool
     */
    protected function isAllow($model): bool
    {
        if (count($model->groups)) {
            return $this->acl->in($model->groups);
        }
        return !boolval(count($model->groups));
    }

    /**
     * @function is_restParams
     *
     * @param mixed $a
     * @return bool
     */
    public function is_restParams($a): bool
    {
        if (is_array($a)) foreach ($a as $v) if (is_array($v)) { return true; } else { return false; }
        return false;
    }

    /**
     * @function arguments
     * Prepare args for closure
     *
     * @var object $value
     * @param callable $fn
     * @param object \Application\Jsonb $model
     * @param object \Application\Jsonb $method
     * @param object \Application\Jsonb $params
     * @return array
     */
    protected function arguments(callable $fn, $model, $method, $params=null): array
    {
        return array_map(function ($item) use ($model, $method, $params) {
        //    $item->value = null;
           switch ($item->name) {
               case substr($item->name, 0, 2 ) === 'db':
               case "acl":
                        // $item->value = $this->{$item->name};
                        return $this->{$item->name};
                    // break;
               default:
                    $value = $method->{$item->name} ?? $model->{$item->name};
                    if ($this->is_restParams($value)) {
                        $requestPool = $this->params4rest($value, $model, $method, $params);
                        foreach ($value as $v) { (new \Application\Parameter($v, $requestPool))->setOwner($this); }
                        $p = \Application\Parameter::filter($requestPool, function($v) { return $v instanceof \Application\Parameter; });
                        // $item->value = new \Application\Jsonb($p, ['owner'=> $this, 'assoc'=>true, 'mode'=>\Application\Jsonb::JSON_ALWAYS]);
                        return new \Application\Jsonb($p, ['owner'=> $this, 'assoc'=>true, 'mode'=>\Application\Jsonb::JSON_ALWAYS]);
                    } else {
                        // if (is_callable($value)) $item->value = $value->bindTo($this);
                        // else $item->value = $value;
                        if ($value instanceof \Closure) return $value->bindTo($this);
                        return $value;
                    }
               }
            //    return $item->value;
               return null;
            },
            (new \ReflectionFunction($fn))->getParameters()
        );
    }

    /**
     *  Native property
     *
     * @param $name
     * @return mixed
     * @throws \Exception
     */
    public function __get ($name)
    {
        if ($this->owner && property_exists($this->owner, $name)) {
            return $this->owner->{$name};
        } else switch ($name) {
            case substr($name, 0, 2) === 'db':
                try {
                    return $this->{$name} = new \Application\PDA($this->cfg->{$name});
                } catch (\Exception $e) {
                    // детали подключения (хост, порт, пользователь) — только в лог, клиенту общий текст
                    error_log($e->getMessage());
                    $this->error[$name] = 'Database unavailable';
                }
                break;
            case "acl":
                return $this->cfg->acl($this->cfg->roles);
            default:
        }

        if (empty($this->error)) throw new \Exception(__CLASS__."->$name property not foudnd!");
    }

    /**
     * Native method
     *
     * @param $name
     * @param $arguments
     * @return mixed
     */
    public function __call($name, $arguments)
    {
        if ($this->owner && method_exists($this->owner, $name)) {
            // раньше читалось СВОЙСТВО $owner->{$name}->bindTo() — у метода такого свойства нет
            return $this->owner->{$name}(...$arguments);
        }
        $fn = $this->cfg->get($name, null);
        if ($fn instanceof \Closure) {
            return call_user_func_array($fn->bindTo($this), $arguments);
        }

        if (empty($this->error)) throw new \Exception(__CLASS__."->$name(...) method not foudnd");
    }

    /**
     * COOKIE
     *
     * @param string $param
     * @param int $opt
     * @return mixed|null
     */
    public function cookie( string $param, int $opt = \Application\Request::DEFAULT)
    {
        if (is_null($this->COOKIE)) {
            $this->COOKIE = [];
            // заголовок называется Cookie (не Cookies), а fallback — $_SERVER['HTTP_COOKIE']
            $cookies = $this->header['Cookie'] ?? $this->header['Cookies'] ?? $_SERVER['HTTP_COOKIE'] ?? '';
            if ($cookies && ($a = explode(";", $cookies))) {
                foreach ($a as $i) {
                    // limit 2: значения base64 заканчиваются на '=' и раньше обрезались до пустой строки
                    $pair = explode("=", trim($i), 2);
                    $key=trim($pair[0]);
                    $p = isset($pair[1]) ? trim($pair[1]) : '';
                    if ($key === '') continue;
                    $this->COOKIE[$key] = null;
                    if ($opt & \Application\Request::BASE64) $this->COOKIE[$key] = base64_decode($p);
                    if ($opt & \Application\Request::OBJECT) {
                        $p = json_decode($this->COOKIE[$key] ?? $p, false, 512, JSON_INVALID_UTF8_IGNORE);
                        if (json_last_error() === JSON_ERROR_NONE) $this->COOKIE[$key] = $p;
                    }
                    if ($opt === \Application\Request::DEFAULT) $this->COOKIE[$key] = \Application\Parameter::ize($p);
                }
            }
        }

        return isset($this->COOKIE[$param]) ? $this->COOKIE[$param] : null;
    }

    /**
     * Генерация заголовка ответа и форматирование кода ответа
     * @param $type
     * @param $params
     * @return mixed
     */
    public function response(string $type, $params = null)
    {
        $code = 200;
        if (array_key_exists($code, \Application\PHPRoll::HTTP_RESPONSE_CODE))  {
            header("HTTP/1.1 {$code} " . \Application\PHPRoll::HTTP_RESPONSE_CODE[$code], false);
        }
        http_response_code(intval($code));
        header('Expires: '. date('r'), false);
        header('Access-Control-Allow-Credentials: true');
        header('X-Powered-By: Roll FW '.\Application\PHPRoll::VERSION,true);

        if (isset($_SERVER['HTTP_USER_AGENT']) && strstr($_SERVER['HTTP_USER_AGENT'], 'MSIE') == false) {
            header('Cache-Control: no-cache', false);
            header('Pragma: no-cache', false);
        } else {
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0', false);
            header('Pragma: public', false);
        }

        $context = null;
        switch ($type)
        {
            case 'file':
                header('Access-Control-Max-Age: 0', false);
                header('Content-Description: File Transfer');
                header('Content-Transfer-Encoding: binary',false);
                header('Connection: Keep-Alive', false);
                header('Cache-Control: must-revalidate');
                $this->set_response_header();

                if ( is_array($params) && isset($params['file']) && is_resource($params['file']) ) {
                    fseek($params['file'], 0);
                    fpassthru($params['file']);
                    fclose($params['file']);
                    exit;
                }
                break;

            case 'json': default:
                header('Content-Description: json data container');
                header('Content-Type: application/json; charset=utf-8');
                header('Access-Control-Max-Age: 0', false);
                header('Access-Control-Allow-Origin: *', false);
                //header('Access-Control-Allow-Credentials: true');
                header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, HEAD, OPTIONS, DELETE', false);
                header('Access-Control-Allow-Headers: Access-Control-Allow-Headers, Origin, Accept, X-Requested-With, Content-Type, Access-Control-Request-Method, Access-Control-Request-Headers, Xhr-Version', false);
                $this->set_response_header();

                switch (gettype($params)) {
                    case 'object':
                    case 'array':
                        $context = json_encode($params,JSON_BIGINT_AS_STRING | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_NUMERIC_CHECK);
                        break;
                    case 'string':
                    default:
                        $context = $params;
                }
                break;
        }

        return $context;
    }

    /**
     * @function crash
     * Crash handler
     *
     * @param \Throwable $e
     *
     */
    function crash(\Throwable $e){
        error_log(get_class($e) . ': ' . $e->getMessage());
        echo $this->response('json', ['result' => 'error', 'code' => 500, 'message' => $e->getMessage()]);
        exit;
    }
}
?>