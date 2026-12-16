<?php

	$page = $_POST;
	$page['url'] = trim($page['url']);



	//Компилируем содержимое страницы
	foreach ($page['content'] as $tag => $value)
	{
		//Скрытые элементы показывать не будем
		if ($value['hidden']) continue;

		switch ($tag[0])
		{
			case "~":
				$tag_name = substr($tag, 1);
				$buffer = explode(':', $value['data']);
				$content[$tag_name]['name'] = $tag_name;
				$content[$tag_name]['type'] = 'object';
				$content[$tag_name]['data']	= $buffer[1].':'.$buffer[2];
				$content[$tag_name]['hidden'] = $value['hidden'] ? 'checked' : null;
				break;
			case "=":
				if ( $value['data'] != '' )
				{
					$tag_name = substr($tag, 1);
					//скрытый тег: флаг живёт на ~-двойнике — его пропустили выше
					if ($page['content']['~'.$tag_name]['hidden']) break;
					$hidden = $content[$tag_name]['hidden']; //TODO:отрефакторить
					$content[$tag_name]['name'] = $tag_name;
					$content[$tag_name]['type'] = 'source';
					$content[$tag_name]['data'] = $value['data'];
					$content[$tag_name]['hidden'] = $hidden; //TODO:отрефакторить
				}

				break;
			case "#":
				if ( $value['data'] != '' )
				{
					$tag_name = substr($tag, 1);
					//скрытый тег: флаг живёт на ~-двойнике — его пропустили выше
					if ($page['content']['~'.$tag_name]['hidden']) break;
					$hidden = $content[$tag_name]['hidden'];
					$content[$tag_name]['name'] = $tag_name;
					$content[$tag_name]['type'] = 'catalog';
					//имя каталога и условие отбора упакованы в data через \n — как в save.php
					$content[$tag_name]['data'] = $value['data']."\n".trim($value['where'] ?? '');
					$content[$tag_name]['hidden'] = $hidden;
				}

				break;
			default:
				$content[$tag]['name'] = $tag;
				$content[$tag]['data'] = $value['data'];
				$content[$tag]['type'] = 'text';
				$content[$tag]['hidden'] = $value['hidden'] ? 'checked' : null;
		}
	}


	$page['content'] = $content ?? [];

	//Запустим контроллер рендеринга страницы
	$APP->controller->run('index', ['APP'=>$APP, 'page'=>$page]);
