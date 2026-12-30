<?php
/**
 * JCC.LK - Authentic Sri Lankan NTC-Style Bus Route Sticker Component
 * Renders Red/Yellow (Normal Non-A/C) or Green/White (Expressway A/C) boards
 * for each Jayathissa Lanka Express vehicle with FM-style bold Sinhala, Tamil & English.
 *
 * Expected variable: $bus (array with id/bus_code/registration_no/is_ac)
 * Optional variable: $stickerCompact (bool)
 */
$stkBusId = (int)($bus['id'] ?? 0);
$stkReg   = strtoupper((string)preg_replace('/[^A-Z0-9]/i', '', (string)($bus['registration_no'] ?? '')));
$stkIsAc  = !empty($bus['is_ac']);

$stkPresets = [
    1 => [
        'theme'   => '',
        'route'   => '22',
        'sub'     => '',
        'l_si'    => 'නුවරගල',
        'l_ta'    => 'நுவரகல',
        'l_en'    => 'NUWARAGALA',
        'r_si'    => 'මහනුවර',
        'r_ta'    => 'கண்டி',
        'r_en'    => 'KANDY',
        'badge'   => 'N',
        'ac_tag'  => '',
    ],
    2 => [
        'theme'   => '',
        'route'   => '283-1',
        'sub'     => '',
        'l_si'    => 'ඉහළ යක්කුරේ',
        'l_ta'    => 'இஹலயக்குரே',
        'l_en'    => 'IHALA YAKKURE',
        'r_si'    => 'මහියංගණය',
        'r_ta'    => 'மஹியங்கனை',
        'r_en'    => 'MAHIYANGANAYA',
        'badge'   => 'N',
        'ac_tag'  => '',
    ],
    3 => [
        'theme'   => '',
        'route'   => '283',
        'sub'     => '',
        'l_si'    => 'දෙහිඅත්තකණ්ඩිය',
        'l_ta'    => 'தெஹியத்தகண்டி',
        'l_en'    => 'DEHIATHTHAKANDIYA',
        'r_si'    => 'මහියංගණය',
        'r_ta'    => 'மஹியங்கனை',
        'r_en'    => 'MAHIYANGANAYA',
        'badge'   => 'N',
        'ac_tag'  => '',
    ],
    4 => [
        'theme'   => 'is-ac',
        'route'   => 'EX1',
        'sub'     => '48',
        'l_si'    => 'දෙහිඅත්තකණ්ඩිය',
        'l_ta'    => 'தெஹியத்தகண்டி',
        'l_en'    => 'DEHIATHTHAKANDIYA',
        'r_si'    => 'කොළඹ',
        'r_ta'    => 'கொழும்பு',
        'r_en'    => 'COLOMBO',
        'badge'   => 'A/C',
        'ac_tag'  => 'A/C',
    ],
];

$stkData = $stkPresets[$stkBusId] ?? null;
if (!$stkData) {
    if (str_contains($stkReg, '7431')) $stkData = $stkPresets[1];
    elseif (str_contains($stkReg, '3774')) $stkData = $stkPresets[2];
    elseif (str_contains($stkReg, '9897')) $stkData = $stkPresets[3];
    elseif (str_contains($stkReg, '1881')) $stkData = $stkPresets[4];
}

if ($stkData):
    $stkCls = 'jcc-route-sticker ' . $stkData['theme'] . (!empty($stickerCompact) ? ' is-compact' : '');
    $isLongNum = strlen($stkData['route']) >= 4;
?>
<div class="<?= e(trim($stkCls)) ?>" role="img" aria-label="Route <?= e($stkData['route']) ?> <?= e($stkData['l_en']) ?> to <?= e($stkData['r_en']) ?>">
    <div class="jcc-stk-side">
        <span class="jcc-stk-circle">&times;</span>
    </div>
    <div class="jcc-stk-dest is-left">
        <span class="jcc-stk-si"><?= e($stkData['l_si']) ?></span>
        <span class="jcc-stk-ta"><?= e($stkData['l_ta']) ?></span>
        <span class="jcc-stk-en"><?= e($stkData['l_en']) ?></span>
    </div>
    <div class="jcc-stk-num">
        <span class="num-main <?= $isLongNum ? 'is-long' : '' ?>"><?= e($stkData['route']) ?></span>
        <?php if ($stkData['sub'] !== ''): ?>
            <span class="num-sub"><?= e($stkData['sub']) ?></span>
        <?php endif; ?>
    </div>
    <div class="jcc-stk-dest is-right">
        <span class="jcc-stk-si"><?= e($stkData['r_si']) ?></span>
        <span class="jcc-stk-ta"><?= e($stkData['r_ta']) ?></span>
        <span class="jcc-stk-en"><?= e($stkData['r_en']) ?></span>
    </div>
    <div class="jcc-stk-side">
        <?php if ($stkData['ac_tag'] !== ''): ?>
            <span class="jcc-stk-circle" style="font-size:.6rem;font-weight:900">NTC</span>
            <span class="jcc-stk-ac-tag"><?= e($stkData['ac_tag']) ?></span>
        <?php else: ?>
            <span class="jcc-stk-circle"><?= e($stkData['badge']) ?></span>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
