<?php

	$content = $APP->controller->run('admin/autoinclude', ['APP'=>$APP]);


	//Подгружаем конфигурацию
	$config = $APP->config->get();

	//Статическая GUI-структура — компаньон index.ini, секция [view]
	$content = array_replace_recursive($content, (array) $config['view']);
	$content = $APP->l10n->translate($content);

	//Получим все версии запрашиваемой страницы
	$versions = (array) $APP->page->versions($_GET['url'], $_GET['lang']);

	//Текущая используемая версия
	$actualPage = $APP->page->get($_GET['url'], $_GET['lang']);

	$previousPage = [];

	//Человекочитаемый вид записи: имя b64:b64 → class:name,
	//object data → коллекция:объект, catalog data → имя — условие отбора
	$decode = function($data)
	{
		if (strpos($data['name'], ':') !== false)
			$data['name'] = implode(':', array_map('base64_decode', explode(':', $data['name'], 2)));

		switch ($data['type'])
		{
			case 'object':
				$data['data'] = implode(':', array_map('base64_decode', explode(':', $data['data'], 2)));
				break;
			case 'catalog':
				list ($catalog, $where) = explode("\n", $data['data'], 2);
				$data['data'] = $catalog.($where ? ' — '.trim($where) : '');
				break;
		}
		return $data;
	};


	foreach ($versions as &$record)
	{
		//Получим страницу из истории
		$currentPage = $APP->page->get($_GET['url'], $_GET['lang'], $record['version']);
		//Если такой страницы уже не существует
		if ($currentPage === null) continue;

		//Скопируем страницу для детализации вывода
		$history[$record['version']]['page'] = $currentPage;
		//Возьмем заголовок той версии в качестве заголовка записи
		$history[$record['version']]['head'] = $currentPage['content']['title']['data'] ?? '';
		//Удалим контент, для экономии озу
		unset($history[$record['version']]['page']['content']);

		//Сравним с предыдущей, что бы вычислисть изменения
		foreach ($currentPage['content'] as $varname => $data)
		{
			//Если эта переменная добавлена
			if (!isset($previousPage['content'][$varname]))
			{
				$history[$record['version']]['insert'][$varname] = $decode($data);
				unset($previousPage['content'][$varname]);
				continue;
			}

			//Если эта переменная была изменена
			if ($previousPage['content'][$varname]['data'] != $data['data'])
			{
				$history[$record['version']]['update'][$varname] = $decode($data);
				unset($previousPage['content'][$varname]);
				continue;
			}

			unset($previousPage['content'][$varname]);
		}

		//Добавим кнопочки
		$history[$record['version']]['button']['view'] = $content['button']['view'];
		$history[$record['version']]['button']['view']['link'] = 'admin/content/page/timeline/version?url='.$_GET['url'].'&lang='.$_GET['lang'].'&version='.$record['version'];

		$history[$record['version']]['button']['rollback'] = $content['button']['rollback'];
		$history[$record['version']]['button']['rollback']['link'] = 'admin/content/page/timeline/rollback?url='.$_GET['url'].'&lang='.$_GET['lang'].'&version='.$record['version'];

		//Если текущая версия актуальна - пометим ее и уберем кнопку
		if ($record['version'] == $actualPage['version'])
		{
			$history[$record['version']]['active'] = true;
			unset($history[$record['version']]['button']['rollback']);
		}


		//Оставшиеся переменные запишем в удаленные - их нет в текущей версии страницы
		if ($previousPage['content'])
			$history[$record['version']]['delete'] = array_map($decode, $previousPage['content']);
		//Теперь это станет предыдущей версией
		$previousPage = $currentPage;
	}

	$content['history']['list'] = array_reverse($history??[]);

	$content['title'] .= $_GET['url'];

	//~ $themelink = $APP->url->home()."views/admin/";
	$APP->template->file('admin/content/page/page.timeline.html')->display($content);


