<?php
declare(strict_types=1);

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

use Typecho\Date;
use TypechoPlugin\VoteMini\Vote;
use Widget\Options;
use Widget\Security;
use Widget\User;

$user = User::alloc();
$user->pass('administrator');

$options = Options::alloc();
$security = Security::alloc();
$actionUrl = $security->getIndex('/action/votemini-admin');
$panelUrl = $options->adminUrl('extending.php?panel=' . rawurlencode('VoteMini/panel.php'), true);
$votes = Vote::listVotes();
$now = time();
$today = (new Date($now))->format('Y-m-d');
$deadlineDefault = $today . 'T23:59:59';
$action = isset($_GET['action']) ? (string) $_GET['action'] : 'list';
$voteId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$resultsData = ($action === 'results' && $voteId > 0) ? Vote::getResults($voteId) : null;

$esc = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

include __TYPECHO_ROOT_DIR__ . '/admin/header.php';
include __TYPECHO_ROOT_DIR__ . '/admin/menu.php';
?>
<style>
.votemini-panel { max-width: 1080px; margin: 20px auto; }
.votemini-card { background: #fff; border: 1px solid #c3c4c7; box-shadow: 0 1px 1px rgba(0, 0, 0, 0.04); margin-bottom: 20px; padding: 20px; }
.votemini-card h3 { margin: 0 0 8px; font-size: 16px; }
.votemini-card .description { color: #646970; margin: 0 0 16px; }
.votemini-form .typecho-form-item { margin-bottom: 16px; }
.votemini-form label { display: block; font-weight: 600; margin-bottom: 6px; }
.votemini-form .votemini-radio { display: inline-flex; align-items: center; gap: 6px; font-weight: 400; margin-right: 18px; }
.votemini-form input[type="text"], .votemini-form input[type="date"], .votemini-form input[type="datetime-local"], .votemini-form textarea { width: 100%; max-width: 640px; box-sizing: border-box; }
.votemini-form input[type="number"] { width: 120px; box-sizing: border-box; }
.votemini-form textarea { min-height: 130px; }
.votemini-table-wrap { overflow-x: auto; }
.votemini-table { width: 100%; border-collapse: collapse; }
.votemini-table th, .votemini-table td { text-align: left; padding: 10px 8px; border-bottom: 1px solid #f0f0f1; vertical-align: top; }
.votemini-table th { font-weight: 600; color: #1d2327; }
.votemini-badge { display: inline-block; padding: 1px 6px; border-radius: 3px; font-size: 12px; line-height: 18px; background: #f0f0f1; color: #50575e; }
.votemini-badge.is-active { background: #edfaef; color: #00a32a; }
.votemini-badge.is-ended { background: #fcf0f1; color: #d63638; }
.votemini-code { display: inline-block; padding: 2px 6px; background: #f6f7f7; border-radius: 3px; font-family: Consolas, Monaco, monospace; font-size: 12px; }
.votemini-delete-form { display: inline; }
.votemini-action-link { text-decoration: none !important; line-height: 28px; }
.votemini-empty { text-align: center; color: #8c8f94; padding: 30px 0; }
.votemini-results-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
.votemini-results-head h3 { margin-bottom: 6px; }
.votemini-results-total { margin: 0 0 6px; font-size: 14px; }
.votemini-results-total strong { font-size: 18px; }
.votemini-result-list { margin-top: 16px; display: grid; gap: 14px; }
.votemini-result-row { border: 1px solid #f0f0f1; border-radius: 4px; padding: 12px; background: #fafafa; }
.votemini-result-top { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; margin-bottom: 8px; }
.votemini-result-label { font-weight: 600; color: #1d2327; word-break: break-word; }
.votemini-result-meta { flex: 0 0 auto; color: #646970; font-size: 13px; }
.votemini-result-percent { font-weight: 600; color: #2271b1; }
.votemini-result-bar { height: 10px; background: #e3e5e7; border-radius: 999px; overflow: hidden; }
.votemini-result-fill { height: 100%; width: 0; background: #2271b1; border-radius: 999px; transition: width 0.3s ease; }
.votemini-results-updated { margin: 12px 0 0 !important; font-size: 12px; }
</style>

<div class="main-header-container" style="padding: 20px;">
    <div class="main-header">
        <h2 class="main-header-title"><?php _e('投票管理'); ?></h2>
    </div>
</div>

<div class="main-container">
    <div class="main-content typecho-page-main" role="main">
        <div class="votemini-panel">
            <?php if ($action === 'results') { ?>
                <?php if ($resultsData === null) { ?>
                <section class="votemini-card">
                    <h3><?php _e('投票比例'); ?></h3>
                    <p class="description"><?php _e('投票不存在或已被删除。'); ?></p>
                    <a class="btn btn-s" style="text-decoration: none !important; line-height: 28px;" href="<?= $esc($panelUrl) ?>"><?php _e('返回投票列表'); ?></a>
                </section>
                <?php } else {
                    $rv = $resultsData['vote'];
                    $rTotal = (int) $resultsData['total'];
                    $rDeadline = (int) $rv['deadline'];
                    $rExpired = !empty($rv['expired']);
                    $rDeadlineText = $rDeadline > 0 ? (new Date($rDeadline))->format('Y-m-d H:i:s') : '长期有效';
                    $rTypeText = $rv['type'] === Vote::TYPE_MULTIPLE
                        ? '多选（最多 ' . (int) $rv['max_select'] . ' 项）'
                        : '单选';
                ?>
                <section class="votemini-card votemini-results"
                         data-vote-id="<?= (int) $rv['id'] ?>"
                         data-endpoint="<?= $esc($actionUrl) ?>">
                    <div class="votemini-results-head">
                        <div>
                            <h3><?php _e('投票比例'); ?>：<?= $esc($rv['title']) ?></h3>
                            <p class="description">
                                <?= $esc($rTypeText) ?> · <?php _e('截止'); ?>：<?= $esc($rDeadlineText) ?>
                                <?php if ($rDeadline > 0) { ?>
                                <span class="votemini-badge <?= $rExpired ? 'is-ended' : 'is-active' ?>"><?= $rExpired ? '已结束' : '进行中' ?></span>
                                <?php } ?>
                            </p>
                        </div>
                        <a class="btn btn-s" style="text-decoration: none !important; line-height: 28px;" href="<?= $esc($panelUrl) ?>"><?php _e('返回投票列表'); ?></a>
                    </div>
                    <p class="votemini-results-total"><?php _e('参与人数'); ?>：<strong id="votemini-total"><?= $rTotal ?></strong></p>
                    <p class="description"><?php _e('百分比 = 该选项票数 / 参与人数，页面每 3 秒自动刷新。'); ?></p>
                    <div class="votemini-result-list" id="votemini-result-list">
                        <?php foreach ($resultsData['options'] as $opt) { ?>
                        <div class="votemini-result-row" data-option-id="<?= (int) $opt['id'] ?>">
                            <div class="votemini-result-top">
                                <span class="votemini-result-label"><?= $esc($opt['label']) ?></span>
                                <span class="votemini-result-meta">
                                    <span class="votemini-result-votes"><?= (int) $opt['votes'] ?></span> <?php _e('票'); ?> ·
                                    <span class="votemini-result-percent"><?= sprintf('%.1f', $opt['percent']) ?>%</span>
                                </span>
                            </div>
                            <div class="votemini-result-bar">
                                <div class="votemini-result-fill" style="width: <?= sprintf('%.1f', min(100, $opt['percent'])) ?>%;"></div>
                            </div>
                        </div>
                        <?php } ?>
                    </div>
                    <p class="description votemini-results-updated" id="votemini-updated"></p>
                </section>
                <script>
                (function () {
                    var root = document.querySelector('.votemini-results');
                    if (!root) return;
                    var endpoint = root.dataset.endpoint;
                    var voteId = root.dataset.voteId;
                    var totalEl = document.getElementById('votemini-total');
                    var updatedEl = document.getElementById('votemini-updated');

                    function refresh() {
                        var sep = endpoint.indexOf('?') === -1 ? '?' : '&';
                        fetch(endpoint + sep + 'do=results&id=' + encodeURIComponent(voteId), {
                            credentials: 'same-origin',
                            headers: { 'X-Requested-With': 'XMLHttpRequest' }
                        })
                            .then(function (response) { return response.json(); })
                            .then(function (res) {
                                if (!res || res.code !== 0 || !res.data) return;
                                if (totalEl) totalEl.textContent = res.data.total;
                                (res.data.options || []).forEach(function (opt) {
                                    var row = root.querySelector('.votemini-result-row[data-option-id="' + opt.id + '"]');
                                    if (!row) return;
                                    var votesEl = row.querySelector('.votemini-result-votes');
                                    var percentEl = row.querySelector('.votemini-result-percent');
                                    var fillEl = row.querySelector('.votemini-result-fill');
                                    if (votesEl) votesEl.textContent = opt.votes;
                                    if (percentEl) percentEl.textContent = Number(opt.percent).toFixed(1) + '%';
                                    if (fillEl) fillEl.style.width = Math.min(100, Number(opt.percent)).toFixed(1) + '%';
                                });
                                if (updatedEl) {
                                    var d = new Date();
                                    var pad = function (n) { return String(n).padStart(2, '0'); };
                                    updatedEl.textContent = '最近更新：' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds());
                                }
                            })
                            .catch(function () {});
                    }

                    refresh();
                    setInterval(refresh, 3000);
                })();
                </script>
                <?php } ?>
            <?php } else { ?>
            <section class="votemini-card">
                <h3><?php _e('创建投票'); ?></h3>
                <p class="description"><?php _e('支持单选/多选、多选最多可选数量与截止日期；游客和登录用户都可以投票；创建后不可编辑。'); ?></p>
                <form method="post" action="<?= $esc($actionUrl) ?>" class="votemini-form">
                    <input type="hidden" name="do" value="create">
                    <div class="typecho-form-item">
                        <label for="votemini-title"><?php _e('投票标题'); ?></label>
                        <input type="text" id="votemini-title" name="title" maxlength="255" required placeholder="<?php _e('例如：你最喜欢的前端框架是？'); ?>">
                    </div>
                    <div class="typecho-form-item">
                        <label><?php _e('投票类型'); ?></label>
                        <label class="votemini-radio"><input type="radio" name="type" value="single" checked> <?php _e('单选'); ?></label>
                        <label class="votemini-radio"><input type="radio" name="type" value="multiple"> <?php _e('多选（可设置最多可选数量）'); ?></label>
                    </div>
                    <div class="typecho-form-item">
                        <label for="votemini-max-select"><?php _e('多选最多可选数量'); ?></label>
                        <input type="number" id="votemini-max-select" name="max_select" min="2" value="2" step="1">
                        <p class="description"><?php _e('仅多选投票生效，最少 2 项；单选固定为 1 项。'); ?></p>
                    </div>
                    <div class="typecho-form-item">
                        <label for="votemini-deadline"><?php _e('截止日期'); ?></label>
                        <input type="datetime-local" id="votemini-deadline" name="deadline" step="1" value="<?= $esc($deadlineDefault) ?>">
                        <p class="description"><?php _e('默认填充为当天 23:59:59，可手动修改时分秒；留空表示长期有效。'); ?></p>
                    </div>
                    <div class="typecho-form-item">
                        <label for="votemini-options"><?php _e('投票选项'); ?></label>
                        <textarea id="votemini-options" name="options" rows="6" required placeholder="<?php _e('每行填写一个选项，至少 2 个，最多 30 个'); ?>"></textarea>
                    </div>
                    <button type="submit" class="btn primary"><?php _e('创建投票'); ?></button>
                </form>
            </section>

            <section class="votemini-card">
                <h3><?php _e('投票列表'); ?></h3>
                <p class="description"><?php _e('在文章或独立页面中插入短代码即可展示投票；点击“查看比例”可实时查看各选项得票比例；投票创建后不可编辑，如需调整请删除后重新创建。'); ?></p>
                <div class="votemini-table-wrap">
                    <table class="votemini-table">
                        <thead>
                            <tr>
                                <th><?php _e('ID'); ?></th>
                                <th><?php _e('标题'); ?></th>
                                <th><?php _e('类型'); ?></th>
                                <th><?php _e('选项数'); ?></th>
                                <th><?php _e('截止日期'); ?></th>
                                <th><?php _e('参与人数'); ?></th>
                                <th><?php _e('短代码'); ?></th>
                                <th><?php _e('操作'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($votes)) { ?>
                            <tr>
                                <td colspan="8" class="votemini-empty"><?php _e('暂无投票，请先在上方创建一个。'); ?></td>
                            </tr>
                            <?php } ?>
                            <?php foreach ($votes as $vote) {
                                $rowVoteId = (int) $vote['id'];
                                $deadline = (int) $vote['deadline'];
                                $maxSelect = (int) $vote['max_select'];
                                $expired = $deadline > 0 && $now > $deadline;
                                $deadlineText = $deadline > 0 ? (new Date($deadline))->format('Y-m-d H:i:s') : '长期有效';
                                $typeText = $vote['type'] === Vote::TYPE_MULTIPLE
                                    ? '多选（最多 ' . $maxSelect . ' 项）'
                                    : '单选';
                            ?>
                            <tr>
                                <td><?= $rowVoteId ?></td>
                                <td><?= $esc($vote['title']) ?></td>
                                <td><?= $esc($typeText) ?></td>
                                <td><?= (int) $vote['option_count'] ?></td>
                                <td>
                                    <?php if ($deadline > 0) { ?>
                                    <span class="votemini-badge <?= $expired ? 'is-ended' : 'is-active' ?>"><?= $expired ? '已结束' : '进行中' ?></span>
                                    <?= $esc($deadlineText) ?>
                                    <?php } else { ?>
                                    <span class="votemini-badge is-active">长期有效</span>
                                    <?php } ?>
                                </td>
                                <td><?= (int) $vote['total_votes'] ?></td>
                                <td><code class="votemini-code">[vote id="<?= $rowVoteId ?>"]</code></td>
                                <td>
                                    <a class="btn btn-s votemini-action-link" href="<?= $esc($panelUrl . '&action=results&id=' . $rowVoteId) ?>"><?php _e('查看比例'); ?></a>
                                    <form method="post" action="<?= $esc($actionUrl) ?>" class="votemini-delete-form" onsubmit="return confirm('确定删除该投票及其全部投票记录吗？');">
                                        <input type="hidden" name="do" value="delete">
                                        <input type="hidden" name="id" value="<?= $rowVoteId ?>">
                                        <button type="submit" class="btn btn-s"><?php _e('删除'); ?></button>
                                    </form>
                                </td>
                            </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            </section>
            <?php } ?>
        </div>
    </div>
</div>
<?php
include __TYPECHO_ROOT_DIR__ . '/admin/copyright.php';
include __TYPECHO_ROOT_DIR__ . '/admin/common-js.php';
include __TYPECHO_ROOT_DIR__ . '/admin/footer.php';
?>
