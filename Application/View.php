<?php
/**
 * View.php
 *
 * @category RIA (Rich Internet Application) / SPA (Single-page Application) PHPRole extend (Frontend RESTfull)
 * @author Андрей Новиков <andrey (at) novikov (dot) be>
 * @data 01/08/2016
 * @status beta
 * @version 0.1.2
 * @revision $Id: View.php 0004 2017-07-24 23:44:01Z $
 */

namespace Application;

#[\AllowDynamicProperties]
class View extends \Application\PHPRoll
{
    private $is_jscript = false;

    /**
     * @function xtemplate
     *
     * @param array $params
     * @return string
     */
    public function xtemplate(array $params =[]): string
    {
        if (!isset($params['id']) && !isset($params['name'])) throw new \Exception('Application\View::script() - необходимо определить id или name!');
        $id = $params['id'] ?? $params['name'];
        if (empty($id)) trigger_error("Application\View::script(...) пустой идентификатор скрипта", E_USER_WARNING);
        // все значения попадают в HTML-атрибуты — экранируем (раньше $id и charset выводились как есть)
        $e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES); };
        $id = $e($id);
        $charset = isset($params['charset']) ? 'charset="'.$e($params['charset']).'"' : '';
        $arguments = isset($params['arguments']) ? 'arguments="'.$e($params['arguments']).'"' : '';
        $before = isset($params['before']) ? 'before="'.$e($params['before']).'"' : '';
        $after = isset($params['after']) ? 'after="'.$e($params['after']).'"' : '';
        $opt = $params['opt'] ?? [];
        $vars = '';
        $a = array_intersect_key( $params, array_flip( preg_grep( '/^tmpl\-.*/i', array_keys( $params ))));
        // было `$vars = ...` — в атрибутах оставался только последний tmpl-*
        if (count($a)) foreach ($a as $key => $item) { $vars .= preg_replace('/[^a-zA-Z0-9_\-]/', '', $key).'="'.$e($item).'" '; }
        $content =<<<EOT
<script id="$id" type="text/x-template" $charset $arguments $vars $before $after>
EOT;
        if (!empty($params['src'])) {
            $opt =  $opt + ['script'=>null,'ext'=>''];
            $content .= $this->context($params['src'], $opt);
        }
        else if (!empty($params['code']) || !empty($params['body'])) $content .= $params['code'] ?? $params['body'];
        else trigger_error("Application\View::script([name='$id']) пустой скрипт", E_USER_WARNING);
        $content .= "</script>";

        return $content;
    }

    /**
     * @function partial
     *
     * @param string | array $script
     * @param boolean $permit
     * @param boolean $deny
     * @return string
     */
    public function partial($script, array $params = ['permit'=>true, 'deny'=>true]): ?string
    {
        $option = ['self' => &$this, 'script' => $script, 'is_allow' => $params['permit'], 'opt'=>$params['opt']??[]];

        try {
            if (is_array($script)) {
                $idx = (count($script) == 2) && !$params['permit'] ? 1 : ($params['permit'] ? 0 : null);
                if (!is_null($idx)) {
                    $option = ['self' => &$this, 'opt'=>$params['opt']??[]];
                    if (array_key_exists('grinder',$params)) $option['grinder'] = $params['grinder'];
                    return $this->context($script[$idx], $option);
                }
            } elseif (is_string($script)) {
                if (array_key_exists('grinder',$params)) $option['grinder'] = $params['grinder'];
                return $params['permit'] || !$params['permit'] && $params['deny'] ? $this->context($script, $option) : null;
            }
        } catch (\Application\ContextException $e) {
            if ($this->is_jscript) {
                \Application\IO::console_error($e,['','']);
            } else {
                // у Jsonb нет метода str() — вызов приводил к исключению
                return $this->context($this->cfg->get('404', '404.phtml'), $option);
            }
        }

        if ((is_array($script) || $script instanceof \Countable) && count($script) == 2) trigger_error("Application\View::partial($script) пустой идентификатор скрипта", E_USER_WARNING);
        return null;
    }

    /**
     * @function jscode
     *
     * @param $script
     * @param array $params
     * @return string|null
     */
    public function jscode($script, array $params = ['permit'=>true, 'deny'=>true]): ?string
    {
        $this->is_jscript = true;
        $params['grinder'] = function ($contex) {
            return  preg_replace('/\/\*([^*]|[\r\n]|(\*+([^*\/]|[\r\n])))*\*+\/|\/\/[^\r\n]*/im','', $contex) ;
        };

        return $this->partial($script, $params);
    }

    /**
     * @function getPattern
     * for RESTfull request
     *
     * @param array $opt
     * @return array|string
     */
    public function getPattern(array $opt)
    {
        if ($this->query_type == '@') { $opt['script'] = null; }
        // $this->path — сегменты без '', '.', '..' (array_filter() выбрасывал сегмент "0" и пропускал '..')
        return parent::tpl($this->path, $opt);
    }

    /**
     * @function is
     * 
     * @param $type
     * @return bool
     */
    public function is($type){
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (is_array($type)) return in_array($method, array_map('strtoupper', $type), true);
        return strtoupper($type) === $method;
    }

    /**
     * @function php2js
     *
     * @param $v
     * @param string $def
     * @return string
     */
    static public function php2js($v, $def='null', array $stat = ['error','warn'])
    {
        if ($v === null || $v === '') return $def;
        // Данные встраиваются в <script>: раньше строка шла без экранирования (кавычка/перевод строки ломали скрипт,
        // `</script>` и `${...}` в сообщении — XSS). Теперь JSON -> строковый литерал JS с HEX-экранированием.
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PARTIAL_OUTPUT_ON_ERROR;
        $text = is_string($v) ? $v : json_encode($v, $flags);
        if ($text === false) return $def;
        $data = json_encode($text, $flags);
        if (count($stat) && is_array($v) && isset($v['result']) && in_array($v['result'], $stat, true)) {
            $level = in_array($v['result'], ['error', 'warn'], true) ? $v['result'] : 'log';
            $message = json_encode(is_scalar($v['message'] ?? '') ? (string)($v['message'] ?? '') : json_encode($v['message'], $flags), $flags);
            return "function() { console.{$level}($message); return str2json($data) }();";
        }

        return "str2json($data)";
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
        switch ($name) {
            case substr($name, 0, 2) === 'db':
                try {
                    return $this->{$name} = new \Application\PDA($this->cfg->{$name});
                } catch (\Exception $e) {
                    error_log($e->getMessage());
                    $this->error[$name] = 'Database unavailable';
                }
                break;
            case "acl":
                return $this->cfg->acl($this->cfg->roles);
            default:
                // get(..., null): в строгом режиме cfg->{$name} бросал «не найден» вместо понятной ошибки ниже
                $v = $this->cfg->get($name, null);
                if ($v) return $v;
        }
        throw new \Exception(__CLASS__."->$name property not foudnd!");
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
        $fn = $this->cfg->get($name, null);
        if ($fn instanceof \Closure) {
            return call_user_func_array($fn->bindTo($this), $arguments);
        }
        throw new \Exception(__CLASS__."->$name(...) method not foudnd");
    }

}

?>