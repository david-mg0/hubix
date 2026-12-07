<?php

foreach (glob(__DIR__ . '/api_v1/*.php') as $routeFile) {
    require $routeFile;
}
