<?php
// INGLIZ TILI IMTIHONI EXCEL SHABLONI — namunali to'ldirilgan .xlsx yuklab
// beradi. O'qituvchi namuna qatorlarini o'z savollariga almashtiradi.
// Format imtihon_en::excel_oqi bilan BIR XIL bo'lishi shart.

require(__DIR__ . '/../../config.php');

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_login();

$ss = new Spreadsheet();
$sheet = $ss->getActiveSheet();
$sheet->setTitle('Imtihon');

$rows = [
    ['TURI', 'MAZMUN (savol / matn / sarlavha)', 'A', 'B', 'C', 'D', 'JAVOB', 'BALL'],

    ['PART', 'Part 1 · Use of English', 'test', '', '', '', '', ''],
    ['TEST', 'I ___ to school every day.', 'go', 'goes', 'going', 'gone', 'A', 1],
    ['TEST', 'She ___ already eaten her lunch.', 'have', 'has', 'had', 'having', 'B', 1],
    ['TEST', 'They ___ football when it started to rain.', 'play', 'played',
        'were playing', 'plays', 'C', 1],

    ['PART', 'Part 2 · Reading', 'reading', '', '', '', '', ''],
    ['INSTR', 'Read the text and answer the questions.', '', '', '', '', '', ''],
    ['MATN', "The History of Tea\n\nTea is one of the most popular drinks in the "
        . "world. It was first discovered in China almost five thousand years ago. "
        . "According to legend, the emperor Shen Nung was sitting under a tree while "
        . "his servant boiled drinking water, when some leaves from the tree blew "
        . "into the water.\n\nTea arrived in Europe in the sixteenth century, and it "
        . "quickly became fashionable among the rich. Today, millions of cups of tea "
        . "are drunk every day across the globe.", '', '', '', '', '', ''],
    ['TEST', 'Where was tea first discovered?', 'Japan', 'China', 'India', 'Europe', 'B', 1],
    ['TFNG', 'Tea was cheap when it first arrived in Europe.', '', '', '', '', 'F', 1],
    ['TFNG', 'The emperor liked the taste of the new drink.', '', '', '', '', 'NG', 1],
    ['GAP', 'Tea arrived in Europe in the ___ century.', '', '', '', '',
        'sixteenth / 16th', 1],

    ['PART', 'Part 3 · Listening', 'listening', '', '', '', '', ''],
    ['INSTR', 'Listen and complete the booking form. Write ONE word or a number '
        . 'in each box.', '', '', '', '', '', ''],
    // MATN ichidagi (1) ______ belgisi: javob katagi matnning O'SHA joyida
    // ochiladi (IELTS form-completion). (1) = partdagi 1-GAP qatori.
    ['MATN', "HOTEL BOOKING FORM\n\nMeeting time: (1) ______ o'clock\n"
        . "Phone number: (2) ______", '', '', '', '', '', ''],
    ['GAP', 'Meeting time', '', '', '', '', '9 / nine', 1],
    ['GAP', 'Phone number', '', '', '', '', '745123', 1],
    ['TEST', 'Where does the conversation take place?', 'at a hotel', 'at a school',
        'at a shop', 'at a station', 'A', 1],

    ['PART', 'Part 4 · Writing', 'writing', '', '', '', '', ''],
    ['ESSAY', "Write about your best friend.\n\nDescribe their appearance and "
        . "character, and explain why you like spending time with them.", '', '', '',
        '', 150, 20],
];

foreach ($rows as $i => $row) {
    foreach ($row as $j => $v) {
        $sheet->getCell([$j + 1, $i + 1])->setValue($v);
    }
}

$n = count($rows);
// Ko'rinish: sarlavha va PART qatorlari ajralib tursin.
$sheet->getStyle('A1:H1')->getFont()->setBold(true);
$sheet->getStyle('A1:H1')->getFill()->setFillType(Fill::FILL_SOLID)
    ->getStartColor()->setRGB('1F2937');
$sheet->getStyle('A1:H1')->getFont()->getColor()->setRGB('FFFFFF');
for ($r = 2; $r <= $n; $r++) {
    if ($sheet->getCell([1, $r])->getValue() === 'PART') {
        $sheet->getStyle("A{$r}:H{$r}")->getFont()->setBold(true);
        $sheet->getStyle("A{$r}:H{$r}")->getFill()->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB('E8EEFC');
    }
}
$sheet->getColumnDimension('A')->setWidth(9);
$sheet->getColumnDimension('B')->setWidth(64);
foreach (['C', 'D', 'E', 'F'] as $c) {
    $sheet->getColumnDimension($c)->setWidth(16);
}
$sheet->getColumnDimension('G')->setWidth(18);
$sheet->getColumnDimension('H')->setWidth(7);
$sheet->getStyle("B2:B{$n}")->getAlignment()->setWrapText(true)
    ->setVertical(Alignment::VERTICAL_TOP);

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="imtihon_shablon.xlsx"');
header('Cache-Control: max-age=0');
(new Xlsx($ss))->save('php://output');
exit;
