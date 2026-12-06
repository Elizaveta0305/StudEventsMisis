<?php

function stud_build_service_memo(array $data): array
{
    $templatePath = dirname(__DIR__) . '/assets/templates/service-memo-template.docx';
    if (!is_file($templatePath) || !is_readable($templatePath)) {
        throw new RuntimeException('Не найден шаблон служебной записки DOCX.');
    }

    $temporaryPath = tempnam(sys_get_temp_dir(), 'stud_memo_');
    if ($temporaryPath === false) {
        throw new RuntimeException('Не удалось подготовить файл служебной записки.');
    }

    try {
        if (!copy($templatePath, $temporaryPath)) {
            throw new RuntimeException('Не удалось скопировать шаблон служебной записки.');
        }

        $zip = new ZipArchive();
        if ($zip->open($temporaryPath) !== true) {
            throw new RuntimeException('Не удалось открыть шаблон служебной записки DOCX.');
        }

        $documentXml = $zip->getFromName('word/document.xml');
        if ($documentXml === false) {
            $zip->close();
            throw new RuntimeException('В шаблоне DOCX отсутствует основной документ.');
        }

        $previousErrorMode = libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $loaded = $document->loadXML($documentXml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorMode);
        if (!$loaded) {
            $zip->close();
            throw new RuntimeException('Не удалось прочитать разметку шаблона DOCX.');
        }

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $body = $xpath->query('/w:document/w:body')->item(0);
        $paragraphs = $xpath->query('/w:document/w:body/w:p');
        if (!$body instanceof DOMElement || $paragraphs === false || $paragraphs->length < 19) {
            $zip->close();
            throw new RuntimeException('Структура шаблона служебной записки не распознана.');
        }

        $paragraphs = iterator_to_array($paragraphs);
        $replaceParagraphText = static function (DOMElement $paragraph, string $text) use ($xpath): void {
            $textNodes = $xpath->query('.//w:t', $paragraph);
            if ($textNodes === false || $textNodes->length === 0) {
                throw new RuntimeException('В шаблоне отсутствует текстовый элемент абзаца.');
            }
            $textNodes->item(0)->textContent = $text;
            for ($index = 1; $index < $textNodes->length; $index++) {
                $textNodes->item($index)->textContent = '';
            }
        };

        $months = [
            1 => 'января', 2 => 'февраля', 3 => 'марта', 4 => 'апреля',
            5 => 'мая', 6 => 'июня', 7 => 'июля', 8 => 'августа',
            9 => 'сентября', 10 => 'октября', 11 => 'ноября', 12 => 'декабря',
        ];
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$data['date']);
        if (!$date) {
            throw new RuntimeException('Для служебной записки указана некорректная дата.');
        }
        $intro = sprintf(
            '%d %s %s года состоялось мероприятие «%s», организаторами которого являлись:',
            (int)$date->format('j'),
            $months[(int)$date->format('n')],
            $date->format('Y'),
            (string)$data['title']
        );
        $replaceParagraphText($paragraphs[3], $intro);

        $sections = [
            ['start' => 4, 'role' => 'organizers'],
            ['start' => 8, 'role' => 'volunteers'],
            ['start' => 12, 'role' => 'participants'],
        ];
        foreach (array_reverse($sections) as $section) {
            $start = $section['start'];
            $prototype = $paragraphs[$start];
            $next = $paragraphs[$start + 3];
            for ($index = $start; $index < $start + 3; $index++) {
                $body->removeChild($paragraphs[$index]);
            }

            $people = $data['roles'][$section['role']] ?? [];
            if (!$people) {
                $people = [['name' => '—', 'group' => '']];
            }

            foreach (array_values($people) as $index => $person) {
                $paragraph = $prototype->cloneNode(true);
                $textNodes = $xpath->query('.//w:t', $paragraph);
                if ($textNodes === false || $textNodes->length < 3) {
                    $zip->close();
                    throw new RuntimeException('Строка участника в шаблоне DOCX имеет неверный формат.');
                }
                $textNodes->item(0)->textContent = trim((string)($person['name'] ?? ''));
                $textNodes->item(1)->textContent = trim((string)($person['group'] ?? ''));
                $textNodes->item(2)->textContent = $index === count($people) - 1 ? '.' : ';';
                $body->insertBefore($paragraph, $next);
            }
        }

        $signerParts = preg_split('/\s+/u', trim((string)$data['signer']), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $surname = array_shift($signerParts) ?? '';
        $initials = implode(' ', array_map(
            static fn(string $part): string => mb_substr($part, 0, 1, 'UTF-8') . '.',
            $signerParts
        ));
        $signatureNodes = $xpath->query('.//w:t', $paragraphs[18]);
        if ($signatureNodes === false || $signatureNodes->length < 3) {
            $zip->close();
            throw new RuntimeException('Строка подписи в шаблоне DOCX имеет неверный формат.');
        }
        $signatureNodes->item(1)->textContent = $surname . ' ';
        $signatureNodes->item(2)->textContent = $initials;

        $updatedXml = $document->saveXML();
        if ($updatedXml === false || !$zip->addFromString('word/document.xml', $updatedXml)) {
            $zip->close();
            throw new RuntimeException('Не удалось сформировать DOCX служебной записки.');
        }
        if (!$zip->close()) {
            throw new RuntimeException('Не удалось сохранить DOCX служебной записки.');
        }

        $contents = file_get_contents($temporaryPath);
        if ($contents === false) {
            throw new RuntimeException('Не удалось прочитать сформированную служебную записку.');
        }
    } finally {
        if (is_file($temporaryPath)) {
            unlink($temporaryPath);
        }
    }

    $safeTitle = preg_replace('/[\x00-\x1F\/\\\\]+/u', '_', (string)$data['title']) ?? 'Мероприятие';
    $safeTitle = mb_substr(trim($safeTitle), 0, 150, 'UTF-8');

    return [
        'name' => 'Служебная записка — ' . ($safeTitle ?: 'Мероприятие') . '.docx',
        'contents' => $contents,
    ];
}
