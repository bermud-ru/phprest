<?php
/**
 * config.php
 *
 * @category SPA
 * @author Андрей Новиков <andrey@novikov.be>
 * @data 07/12/2015
 *
 */
namespace Application;

return array(
    'app' => 'http://localhost',
    'basedir' => __DIR__,
    'view' => __DIR__.'/Application/view/',
    '404' => '404.phtml',
    /**
     * Маршрутизатор. Вызывается как $this->cfg->route($opt) с ОДНИМ аргументом, $this — объект View.
     * Прежняя сигнатура function($app, $path) приводила к ArgumentCountError.
     */
    'route' => function(array $opt = [])
    {
        return $this->response('view', ['pattern' => $this->getPattern(['script' => 'index'])]);
    },
    'mail'=>['from'=>'andrey@novikov.be']
);
