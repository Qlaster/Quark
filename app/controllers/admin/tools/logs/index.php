<?php

	$content = $APP->controller->run('admin/autoinclude', ['APP'=>$APP]);

	//Статическая GUI-структура — компаньон-ini [view] + перевод
	$cfg = $APP->config->get();
	$content = array_replace_recursive($content, (array) $cfg['view']);
	$content = $APP->l10n->translate($content);

	$content['title'] = $content['logs']['head'];

	//Корень логов — из конфигурации фасада log (dir), а не зашитый путь
	$root     = rtrim($APP->log->config['dir'] ?? 'app/logs', '/');
	$channels = array_map('basename', (array) glob("$root/*", GLOB_ONLYDIR));

	//Каталог трафика исключаем — у него свой просмотрщик (Журнал);
	//берём его из конфигурации модели, а не зашиваем имя
	$trafficDir = (string) ($APP->traffic->config['folder'] ?? '');
	if ($trafficDir !== '' and strpos("$trafficDir/", "$root/") === 0)
		$channels = array_diff($channels, [basename($trafficDir)]);
	$channels = array_values($channels);
	sort($channels);

	//Активный канал — из GET, иначе первый
	$channel = basename((string) ($_GET['channel'] ?? ''));
	if (!in_array($channel, $channels, true)) $channel = $channels[0] ?? null;

	//Файлы канала — *.log, свежие сверху
	$files = $channel ? array_map('basename', (array) glob("$root/$channel/*.log")) : [];
	rsort($files);

	//Режим просмотра: если ВСЕ файлы канала названы датами (Y-m-d.log) —
	//срез дат как в Журнале; иначе (services/tests) — выбор файла
	$dated = $files
		&& !array_filter($files, function($f){ return !preg_match('/^\d{4}-\d{2}-\d{2}\.log$/', $f); });
	$content['logs']['dated'] = (bool) $dated;

	if ($dated)
	{
		//диапазон по умолчанию — день свежайшего файла
		$latest = date('d.m.Y', strtotime(basename($files[0], '.log')));
		$content['datestart'] = $_GET['datestart'] ?: $latest;
		$content['dateend']   = $_GET['dateend']   ?: $latest;
	}
	else
	{
		//Активный файл — из GET, иначе свежайший
		$file = basename((string) ($_GET['file'] ?? ''));
		if (!in_array($file, $files, true)) $file = $files[0] ?? null;
		$content['file']['value'] = $file;

		//Файлы активного канала — options селекта
		foreach ($files as $f)
			$content['logs']['files']['list'][$f] = [
				'head'   => $f,
				'active' => $f === $file,
			];
	}

	//Вкладки каналов — узлы с head/link (обычные ссылки: вкладка = GET-параметр)
	foreach ($channels as $chan)
		$content['logs']['tabs']['list'][$chan] = [
			'head'   => $chan,
			'link'   => 'admin/tools/logs?channel='.urlencode($chan),
			'active' => $chan === $channel,
		];

	$content['channel'] = $channel;

	$APP->template->file('admin/tools/logs/logs.html')->display($content);
