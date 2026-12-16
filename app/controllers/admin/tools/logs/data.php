<?php
/*
 * logs/data.php — server-side источник DataTables для просмотра канала логов.
 *
 * GET: channel (каталог в app/logs), file (*.log внутри канала)
 *      + стандартные параметры DataTables 1.10:
 *        draw, start, length, search[value], order[i][column|dir]
 *
 * Ответ: {draw, recordsTotal, recordsFiltered, data:[{date,level,message}]}
 *
 * Хранилище файловое: полный скан файла при каждом запросе
 * (дешёвый sequential I/O), в браузер уходит только страница.
 * Разбор строки: "[YYYY-MM-DD HH:MM:SS] [channel] LEVEL: сообщение",
 * неразобранные строки выводятся как есть (level пуст).
 */

	header('Content-Type: application/json');

	try
	{
		$root    = rtrim($APP->log->config['dir'] ?? 'app/logs', '/');
		$channel = basename((string) ($_GET['channel'] ?? ''));
		$file    = basename((string) ($_GET['file'] ?? ''));

		//белый список каналов — только реально существующие каталоги (защита от ../)
		$channels = array_map('basename', (array) glob("$root/*", GLOB_ONLYDIR));
		if (!in_array($channel, $channels, true))
			throw new ErrorException("Unknown channel '$channel'", 400);

		//Два режима: срез дат (datestart/dateend, dd.mm.yyyy — файлы Y-m-d.log
		//диапазона) либо одиночный файл (file — whitelist по glob)
		$datestart = trim((string) ($_GET['datestart'] ?? ''));
		$dateend   = trim((string) ($_GET['dateend']   ?? ''));
		$paths     = [];

		if ($datestart !== '' and $dateend !== '')
		{
			$ds = DateTime::createFromFormat('d.m.Y', $datestart);
			$de = DateTime::createFromFormat('d.m.Y', $dateend);
			if (!$ds or !$de or $ds > $de)
				throw new ErrorException("Bad date range '$datestart'..'$dateend'", 400);

			for ($d = clone $ds; $d <= $de; $d->modify('+1 day'))
			{
				$p = "$root/$channel/".$d->format('Y-m-d').".log";
				if (is_file($p)) $paths[] = $p;
			}
		}
		else
		{
			$files = array_map('basename', (array) glob("$root/$channel/*.log"));
			if (!in_array($file, $files, true))
				throw new ErrorException("Unknown file '$file' in channel '$channel'", 400);
			$paths[] = "$root/$channel/$file";
		}

		$search = trim((string) ($_GET['search']['value'] ?? ''));
		$start  = max(0, (int) ($_GET['start']  ?? 0));
		$length = (int) ($_GET['length'] ?? 25); if ($length < 1) $length = 25;
		$draw   = (int) ($_GET['draw'] ?? 0);

		//порядок по времени: файл хронологичен, desc = с конца
		$orderDir = strtolower((string) ($_GET['order'][0]['dir'] ?? 'desc')) === 'asc' ? 1 : -1;

		//уровень → bootstrap-класс бейджа
		$LEVELS = [
			'DEBUG'     => 'label-default',
			'INFO'      => 'label-primary',
			'NOTICE'    => 'label-info',
			'WARNING'   => 'label-warning',
			'ERROR'     => 'label-danger',
			'CRITICAL'  => 'label-danger',
			'ALERT'     => 'label-danger',
			'EMERGENCY' => 'label-danger',
		];

		//разбор "[ts] [chan] LEVEL: msg"; промах — сырая строка
		$parse = function ($line) {
			if (preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]\s+\[[^\]]*\]\s+(\w+):\s*(.*)$/', $line, $m))
				return ['time' => $m[1], 'level' => $m[2], 'message' => $m[3]];
			return ['time' => '', 'level' => '', 'message' => $line];
		};

		//скан файлов: поиск подстрокой по сырой строке
		$total = 0; $lines = [];
		foreach ($paths as $path)
		{
			$fp = fopen($path, 'r');
			while (($line = fgets($fp)) !== false)
			{
				$line = rtrim($line, "\r\n");
				if ($line === '') continue;
				$total++;
				if ($search !== '' and mb_stripos($line, $search) === false) continue;
				$lines[] = $line;
			}
			fclose($fp);
		}

		//сортировка только по дате (других колонок нет): desc = обратный порядок
		if ($orderDir === -1) $lines = array_reverse($lines);

		//страница: разбор только среза
		$h   = function ($v) { return htmlspecialchars((string) $v); };
		$out = [];
		foreach (array_slice($lines, $start, $length) as $line)
		{
			$r = $parse($line);
			$out[] = [
				'date'    => $r['time'],
				'level'   => $r['level']
					? '<span class="label '.($LEVELS[strtoupper($r['level'])] ?? 'label-default')
					  .'">'.$h($r['level']).'</span>'
					: '',
				'message' => '<span class="log-line" title="'.$h($r['message']).'">'
				             .$h(mb_strimwidth($r['message'], 0, 200, '…')).'</span>',
			];
		}

		echo json_encode([
			'draw'            => $draw,
			'recordsTotal'    => $total,
			'recordsFiltered' => count($lines),
			'data'            => $out,
		]);
	}
	catch (Exception $e)
	{
		http_response_code(500);
		echo json_encode(['error' => $e->getMessage()]);
	}
