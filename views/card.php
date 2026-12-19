<?php
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$optionCount = count($options);
$isMultiple = $type === \TypechoPlugin\VoteMini\Vote::TYPE_MULTIPLE;
$isCollapsible = $optionCount > 9;
$optionsContainerClass = 'vote-card-options';
if ($isCollapsible) {
    $optionsContainerClass .= ' collapsed';
}
$limitText = $isMultiple ? '最多选' . $maxSelect . '项' : '最多选1项';
$indicatorRole = $isMultiple ? 'checkbox' : 'radio';
$deadlineAttr = $deadline > 0 ? date('c', $deadline) : '';
?>
<div class="<?= $esc(implode(' ', $cardClasses)) ?>"
     data-vote="<?= (int) $vote['id'] ?>"
     data-type="<?= $esc($type) ?>"
     data-max="<?= $isMultiple ? (int) $maxSelect : 1 ?>"
     <?php if ($deadlineAttr !== '') { ?>data-deadline="<?= $esc($deadlineAttr) ?>"<?php } ?>
     data-api="<?= $esc($apiUrl) ?>"
     data-token="<?= $esc($token) ?>"
     data-state="<?= $esc($stateJson) ?>">
    <div class="vote-card-header">
        <div class="vote-card-title" title="<?= $esc($vote['title']) ?>"><?php if ($isMultiple) { ?><span class="vote-card-multi-tag">多选</span><?php } ?><?= $esc($vote['title']) ?></div>
    </div>
    <div class="<?= $esc($optionsContainerClass) ?>">
        <div class="vote-card-options-desc">
            <span class="vote-card-options-label">投票选项</span>
            <span class="vote-card-options-limit"><?= $esc($limitText) ?></span>
        </div>
        <?php foreach ($options as $option) {
            $optionId = (int) $option['id'];
            $count = $showResults ? (int) $option['votes'] : 0;
            $percent = $showResults && $total > 0 ? round($count / $total * 100, 1) : 0.0;
            $isChoice = in_array($optionId, $selected, true);
            $isHighest = $showResults && $count > 0 && $count === $maxVotes;

            $optionClasses = ['vote-card-option'];
            if ($isChoice) {
                $optionClasses[] = 'is-user-choice';
            }
            if ($isHighest) {
                $optionClasses[] = 'highest-vote';
            }
        ?>
        <div class="<?= $esc(implode(' ', $optionClasses)) ?>" data-option="<?= $optionId ?>">
            <div class="vote-card-progress" style="width: <?= sprintf('%.1f', $percent) ?>%;"></div>
            <div class="vote-card-content">
                <div class="vote-card-text">
                    <div class="vote-card-label" title="<?= $esc($option['label']) ?>"><?= $esc($option['label']) ?></div>
                    <span class="vote-card-check">
                        <svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M10 15.172L19.192 5.979L20.607 7.393L10 18L3.393 11.393L4.807 9.979L10 15.172Z"></path></svg>
                    </span>
                </div>
                <div class="vote-card-meta">
                    <span class="vote-card-percent"><?= $showResults ? sprintf('%.1f%%', $percent) : '' ?></span>
                    <span class="vote-card-indicator" role="<?= $esc($indicatorRole) ?>" aria-checked="false" tabindex="0">
                        <span class="vote-card-indicator-inner"></span>
                    </span>
                </div>
            </div>
        </div>
        <?php } ?>
    </div>
    <?php if ($isCollapsible) { ?>
    <div class="vote-card-expand">
        <button class="vote-card-expand-btn" type="button" aria-expanded="false">
            <span class="vote-card-expand-text">展开全部选项</span>
            <svg class="vote-card-expand-arrow" aria-hidden="true" viewBox="0 0 24 24">
                <path d="M11.9999 13.1714L16.9497 8.22168L18.3639 9.63589L11.9999 15.9999L5.63599 9.63589L7.0502 8.22168L11.9999 13.1714Z"></path>
            </svg>
        </button>
    </div>
    <?php } ?>
    <div class="vote-card-footer">
        <span class="vote-card-footer-left">
            <span class="vote-card-join-num"><span class="vote-card-join-count"><?php if ($showResults) { ?><?= (int) $total ?><?php } ?></span><span class="vote-card-join-unit"><?php if ($showResults) { ?>人参与<?php } ?></span></span>
            <span class="vote-card-deadline"><?= $esc($deadlineText) ?></span>
        </span>
        <button class="vote-card-submit" type="button"></button>
        <span class="vote-card-voted-text"><?php if ($voted) { ?>已投票<?php } elseif ($guestLocked && !$expired) { ?>请登录后投票<?php } ?></span>
    </div>
</div>
