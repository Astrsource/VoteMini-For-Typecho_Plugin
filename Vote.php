<?php
declare(strict_types=1);

namespace TypechoPlugin\VoteMini;

use Typecho\Common;
use Typecho\Date;
use Typecho\Db;
use Typecho\Request;
use Widget\Options;
use Widget\Security;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 投票数据与渲染逻辑
 *
 * 只包含单选/多选、截止日期两个配置维度，创建后不提供任何更新方法。
 */
class Vote
{
    public const TYPE_SINGLE = 'single';
    public const TYPE_MULTIPLE = 'multiple';
    public const MIN_OPTIONS = 2;
    public const MAX_OPTIONS = 30;
    public const GUEST_COOKIE = 'votemini_guest';

    /**
     * 安装数据表
     */
    public static function install(): void
    {
        $db = Db::get();
        $prefix = $db->getPrefix();
        $sqlFile = __DIR__ . '/install.sql';
        if (!is_file($sqlFile)) {
            throw new \RuntimeException('缺少 install.sql 文件');
        }

        $sql = str_replace('%prefix%', $prefix, (string) file_get_contents($sqlFile));
        $statements = array_filter(array_map('trim', explode(';', $sql)));
        foreach ($statements as $statement) {
            $db->query($statement);
        }

        self::migrateSchema();
    }

    /**
     * 为已存在的旧表补齐 IP 兜底所需的指纹字段与索引
     */
    private static function migrateSchema(): void
    {
        $db = Db::get();
        $prefix = $db->getPrefix();
        $table = "{$prefix}votemini_record";

        $columns = array_map(static function (array $column): string {
            return (string) $column['Field'];
        }, $db->fetchAll("SHOW COLUMNS FROM `{$table}`"));

        if (!in_array('ip_hash', $columns, true)) {
            $db->query("ALTER TABLE `{$table}` ADD COLUMN `ip_hash` CHAR(64) NOT NULL DEFAULT '' AFTER `voter_key`");
        }
        if (!in_array('ua_hash', $columns, true)) {
            $db->query("ALTER TABLE `{$table}` ADD COLUMN `ua_hash` CHAR(64) NOT NULL DEFAULT '' AFTER `ip_hash`");
        }

        $indexes = array_map(static function (array $index): string {
            return (string) $index['Key_name'];
        }, $db->fetchAll("SHOW INDEX FROM `{$table}`"));

        if (!in_array('idx_vote_fingerprint', $indexes, true)) {
            $db->query("ALTER TABLE `{$table}` ADD KEY `idx_vote_fingerprint` (`vote_id`, `ip_hash`, `ua_hash`)");
        }
    }

    /**
     * 删除全部投票数据表
     */
    public static function dropTables(): void
    {
        $db = Db::get();
        $prefix = $db->getPrefix();
        $db->query("DROP TABLE IF EXISTS `{$prefix}votemini_record`");
        $db->query("DROP TABLE IF EXISTS `{$prefix}votemini_option`");
        $db->query("DROP TABLE IF EXISTS `{$prefix}votemini_vote`");
    }

    /**
     * 后台列表（附带选项数与参与人数）
     */
    public static function listVotes(): array
    {
        $db = Db::get();
        $prefix = $db->getPrefix();
        $sql = "SELECT v.id, v.title, v.type, v.max_select, v.deadline, v.created_at,
                       (SELECT COUNT(*) FROM `{$prefix}votemini_option` o WHERE o.vote_id = v.id) AS option_count,
                       (SELECT COUNT(*) FROM `{$prefix}votemini_record` r WHERE r.vote_id = v.id) AS total_votes
                FROM `{$prefix}votemini_vote` v
                ORDER BY v.id DESC";

        return $db->fetchAll($sql);
    }

    /**
     * 获取投票及其选项
     */
    public static function find(int $voteId): ?array
    {
        $db = Db::get();
        $vote = $db->fetchRow(
            $db->select()->from('table.votemini_vote')->where('id = ?', $voteId)
        );
        if (!$vote) {
            return null;
        }

        $vote['options'] = self::getOptions($voteId);
        return $vote;
    }

    /**
     * 获取选项列表
     */
    public static function getOptions(int $voteId): array
    {
        $db = Db::get();
        return $db->fetchAll(
            $db->select()
                ->from('table.votemini_option')
                ->where('vote_id = ?', $voteId)
                ->order('sort', Db::SORT_ASC)
                ->order('id', Db::SORT_ASC)
        );
    }

    /**
     * 创建投票（创建后不提供编辑）
     */
    public static function create(string $title, string $type, int $deadline, array $options, int $maxSelect = 0): int
    {
        $title = trim($title);
        if ($title === '') {
            throw new \InvalidArgumentException('请填写投票标题');
        }
        if (self::strLength($title) > 255) {
            throw new \InvalidArgumentException('投票标题不能超过 255 个字符');
        }
        if (!in_array($type, [self::TYPE_SINGLE, self::TYPE_MULTIPLE], true)) {
            throw new \InvalidArgumentException('投票类型无效');
        }
        if ($deadline < 0) {
            throw new \InvalidArgumentException('截止日期无效');
        }
        if ($deadline > 0 && $deadline <= time()) {
            throw new \InvalidArgumentException('截止日期必须晚于当前时间');
        }

        $labels = [];
        foreach ($options as $option) {
            $label = trim((string) $option);
            if ($label === '') {
                continue;
            }
            if (self::strLength($label) > 255) {
                throw new \InvalidArgumentException('选项内容不能超过 255 个字符');
            }
            if (in_array($label, $labels, true)) {
                throw new \InvalidArgumentException('选项内容不能重复');
            }
            $labels[] = $label;
        }

        if (count($labels) < self::MIN_OPTIONS) {
            throw new \InvalidArgumentException('至少需要填写 ' . self::MIN_OPTIONS . ' 个选项');
        }
        if (count($labels) > self::MAX_OPTIONS) {
            throw new \InvalidArgumentException('选项数量不能超过 ' . self::MAX_OPTIONS . ' 个');
        }

        if ($type === self::TYPE_SINGLE) {
            $maxSelect = 1;
        } else {
            if ($maxSelect < 2) {
                throw new \InvalidArgumentException('多选最多可选数量不能小于 2');
            }
            if ($maxSelect > count($labels)) {
                throw new \InvalidArgumentException('多选最多可选数量不能超过选项数量（' . count($labels) . '）');
            }
        }

        $db = Db::get();
        $db->query('START TRANSACTION', Db::WRITE);
        try {
            $voteId = (int) $db->query(
                $db->insert('table.votemini_vote')->rows([
                    'title' => $title,
                    'type' => $type,
                    'max_select' => $maxSelect,
                    'deadline' => $deadline,
                    'created_at' => time(),
                ])
            );
            if ($voteId <= 0) {
                throw new \RuntimeException('创建投票失败');
            }

            foreach ($labels as $index => $label) {
                $db->query(
                    $db->insert('table.votemini_option')->rows([
                        'vote_id' => $voteId,
                        'label' => $label,
                        'sort' => $index + 1,
                        'votes' => 0,
                    ])
                );
            }

            $db->query('COMMIT', Db::WRITE);
            return $voteId;
        } catch (\Throwable $e) {
            $db->query('ROLLBACK', Db::WRITE);
            throw $e;
        }
    }

    /**
     * 删除投票及其选项、记录
     */
    public static function delete(int $voteId): void
    {
        if ($voteId <= 0) {
            throw new \InvalidArgumentException('投票不存在');
        }

        $db = Db::get();
        $db->query('START TRANSACTION', Db::WRITE);
        try {
            $db->query($db->delete('table.votemini_record')->where('vote_id = ?', $voteId));
            $db->query($db->delete('table.votemini_option')->where('vote_id = ?', $voteId));
            $db->query($db->delete('table.votemini_vote')->where('id = ?', $voteId));
            $db->query('COMMIT', Db::WRITE);
        } catch (\Throwable $e) {
            $db->query('ROLLBACK', Db::WRITE);
            throw $e;
        }
    }

    /**
     * 提交投票
     *
     * @param array $optionIds 选中的选项 ID
     * @return array{total:int,results:array<string,int>,selected:array<int,string>,voted:bool,expired:bool}
     */
    public static function submit(int $voteId, array $optionIds, string $voterKey, int $uid): array
    {
        $db = Db::get();
        $vote = self::find($voteId);
        if (!$vote) {
            throw new \InvalidArgumentException('投票不存在');
        }

        $deadline = (int) $vote['deadline'];
        if ($deadline > 0 && time() > $deadline) {
            throw new \InvalidArgumentException('投票已结束');
        }
        if ($uid <= 0 && !Plugin::allowGuestVoting()) {
            throw new \InvalidArgumentException('仅登录用户可参与投票');
        }

        $options = $vote['options'];
        if (empty($options)) {
            throw new \InvalidArgumentException('投票选项不存在');
        }

        $validIds = array_map(static function (array $option): int {
            return (int) $option['id'];
        }, $options);

        $selected = array_values(array_unique(array_filter(
            array_map('intval', $optionIds),
            static function (int $id): bool {
                return $id > 0;
            }
        )));

        if (empty($selected)) {
            throw new \InvalidArgumentException('请至少选择一个选项');
        }

        foreach ($selected as $optionId) {
            if (!in_array($optionId, $validIds, true)) {
                throw new \InvalidArgumentException('存在无效的选项');
            }
        }

        $type = (string) $vote['type'];
        if ($type === self::TYPE_SINGLE && count($selected) !== 1) {
            throw new \InvalidArgumentException('单选投票只能选择一个选项');
        }
        if ($type !== self::TYPE_SINGLE && $type !== self::TYPE_MULTIPLE) {
            throw new \InvalidArgumentException('投票类型无效');
        }
        $maxSelect = (int) $vote['max_select'];
        if ($type === self::TYPE_MULTIPLE && count($selected) > $maxSelect) {
            throw new \InvalidArgumentException('最多选择 ' . $maxSelect . ' 项');
        }

        sort($selected, SORT_NUMERIC);

        [$ipHash, $uaHash] = self::guestFingerprint();

        $db->query('START TRANSACTION', Db::WRITE);
        try {
            $exists = self::findRecord($voteId, $uid, $uid > 0 ? null : $voterKey);
            if ($exists) {
                throw new \InvalidArgumentException('您已经投过票了');
            }

            $db->query(
                $db->insert('table.votemini_record')->rows([
                    'vote_id' => $voteId,
                    'voter_key' => $voterKey,
                    'uid' => $uid,
                    'ip_hash' => $ipHash,
                    'ua_hash' => $uaHash,
                    'option_ids' => implode(',', $selected),
                    'created_at' => time(),
                ])
            );

            foreach ($selected as $optionId) {
                $db->query(
                    $db->update('table.votemini_option')
                        ->expression('votes', 'votes + 1')
                        ->where('id = ? AND vote_id = ?', $optionId, $voteId)
                );
            }

            $db->query('COMMIT', Db::WRITE);
        } catch (\Throwable $e) {
            $db->query('ROLLBACK', Db::WRITE);
            if ($e instanceof \InvalidArgumentException) {
                throw $e;
            }
            $message = $e->getMessage();
            if (
                stripos($message, 'Duplicate') !== false
                || (string) $e->getCode() === '23000'
                || strpos($message, '1062') !== false
            ) {
                throw new \InvalidArgumentException('您已经投过票了');
            }
            throw new \RuntimeException('投票失败，请稍后重试');
        }

        $fresh = self::find($voteId);
        $stats = self::getStats($voteId, $fresh['options']);

        return [
            'total' => $stats['total'],
            'results' => $stats['results'],
            'selected' => array_map('strval', $selected),
            'voted' => true,
            'expired' => $deadline > 0 && time() > $deadline,
        ];
    }

    /**
     * 统计参与人数与各选项票数
     */
    public static function getStats(int $voteId, array $options): array
    {
        $db = Db::get();
        $row = $db->fetchRow(
            $db->select('COUNT(*) AS total')
                ->from('table.votemini_record')
                ->where('vote_id = ?', $voteId)
        );
        $total = (int) $row['total'];

        $results = [];
        foreach ($options as $option) {
            $results[(string) $option['id']] = (int) $option['votes'];
        }

        return [
            'total' => $total,
            'results' => $results,
        ];
    }

    /**
     * 获取投票比例数据（后台实时查看）
     */
    public static function getResults(int $voteId): ?array
    {
        $vote = self::find($voteId);
        if (!$vote) {
            return null;
        }

        $stats = self::getStats($voteId, $vote['options']);
        $total = (int) $stats['total'];

        $options = [];
        foreach ($vote['options'] as $option) {
            $count = (int) $option['votes'];
            $percent = $total > 0 ? round($count / $total * 100, 1) : 0.0;
            $options[] = [
                'id' => (int) $option['id'],
                'label' => (string) $option['label'],
                'votes' => $count,
                'percent' => $percent,
            ];
        }

        $deadline = (int) $vote['deadline'];
        return [
            'vote' => [
                'id' => (int) $vote['id'],
                'title' => (string) $vote['title'],
                'type' => (string) $vote['type'],
                'max_select' => (int) $vote['max_select'],
                'deadline' => $deadline,
                'expired' => $deadline > 0 && time() > $deadline,
            ],
            'total' => $total,
            'options' => $options,
        ];
    }

    /**
     * 渲染前台投票卡片
     */
    public static function renderCard(int $voteId): string
    {
        $vote = self::find($voteId);
        if (!$vote) {
            return '<div class="vote-card"><div class="vote-card-header"><div class="vote-card-title">投票不存在或已被删除</div></div></div>';
        }

        $options = $vote['options'];
        $type = $vote['type'] === self::TYPE_MULTIPLE ? self::TYPE_MULTIPLE : self::TYPE_SINGLE;
        $deadline = (int) $vote['deadline'];
        $now = time();
        $expired = $deadline > 0 && $now > $deadline;

        $user = User::alloc();
        $uid = $user->hasLogin() ? (int) $user->uid : 0;
        $guestLocked = $uid === 0 && !Plugin::allowGuestVoting();

        $record = null;
        if (!$guestLocked) {
            $voterKey = self::currentVoterKey(true);
            $record = self::findRecord($voteId, $uid, $voterKey);
        }

        $voted = $record !== null;
        $selected = [];
        if ($voted) {
            foreach (explode(',', (string) $record['option_ids']) as $selectedId) {
                $selectedId = (int) $selectedId;
                if ($selectedId > 0) {
                    $selected[] = $selectedId;
                }
            }
        }

        $stats = self::getStats($voteId, $options);
        $total = $stats['total'];
        $results = $stats['results'];
        $maxSelect = $type === self::TYPE_MULTIPLE ? (int) $vote['max_select'] : 1;
        // 未投票且未截止时不输出结果，避免通过页面源码或文章摘要泄露投票比例
        $showResults = $voted || $expired;
        $displayTotal = $showResults ? $total : 0;
        $displayResults = $showResults ? $results : [];

        $maxVotes = 0;
        if ($showResults) {
            foreach ($options as $option) {
                $count = (int) $option['votes'];
                if ($count > $maxVotes) {
                    $maxVotes = $count;
                }
            }
        }

        $optionsWidget = Options::alloc();
        $security = Security::alloc();
        $apiUrl = Common::url('action/votemini-vote', $optionsWidget->index);
        $token = $security->getToken('votemini');

        $cardClasses = ['vote-card'];
        if ($voted) {
            $cardClasses[] = 'is-voted';
        }
        if ($expired) {
            $cardClasses[] = 'is-expired';
            $cardClasses[] = 'ended';
        }
        if ($guestLocked) {
            $cardClasses[] = 'is-locked';
        }

        if ($expired) {
            $deadlineText = '投票已结束';
        } elseif ($deadline > 0) {
            $deadlineText = '截止日期 ' . (new Date($deadline))->format('Y-m-d H:i');
        } else {
            $deadlineText = '长期有效';
        }

        $state = [
            'total' => $displayTotal,
            'results' => (object) $displayResults,
            'selected' => array_map('strval', $selected),
            'voted' => $voted,
            'expired' => $expired,
            'locked' => $guestLocked,
        ];
        $stateJson = json_encode(
            $state,
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        $esc = static function ($value): string {
            return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };

        ob_start();
        require __DIR__ . '/views/card.php';
        return (string) ob_get_clean();
    }

    /**
     * 查找当前投票人的投票记录
     *
     * 登录用户直接按 uid 判重；游客先按 Cookie 令牌标识判重，
     * 兼容旧版记录后，开启 IP 兜底时再按 IP + UA 指纹补充判重。
     */
    public static function findRecord(int $voteId, int $uid, ?string $voterKey): ?array
    {
        $db = Db::get();
        if ($uid > 0) {
            return $db->fetchRow(
                $db->select()
                    ->from('table.votemini_record')
                    ->where('vote_id = ? AND uid = ?', $voteId, $uid)
                    ->limit(1)
            );
        }
        if ($voterKey === null || $voterKey === '') {
            return null;
        }

        $record = $db->fetchRow(
            $db->select()
                ->from('table.votemini_record')
                ->where('vote_id = ? AND voter_key = ?', $voteId, $voterKey)
                ->limit(1)
        );
        if ($record) {
            return $record;
        }

        /** 兼容旧版含 IP / UA 的 voter_key，避免升级前已投票的游客被判为新用户 */
        $guestToken = self::sanitizeGuestToken((string) ($_COOKIE[self::GUEST_COOKIE] ?? ''));
        if ($guestToken !== '') {
            $request = Request::getInstance();
            $legacyKey = self::legacyGuestVoterKey(
                $guestToken,
                $request->getIp(),
                (string) $request->getAgent()
            );
            if ($legacyKey !== $voterKey) {
                $record = $db->fetchRow(
                    $db->select()
                        ->from('table.votemini_record')
                        ->where('vote_id = ? AND voter_key = ?', $voteId, $legacyKey)
                        ->limit(1)
                );
                if ($record) {
                    return $record;
                }
            }
        }

        if (!Plugin::ipFallbackEnabled()) {
            return null;
        }

        [$ipHash, $uaHash] = self::guestFingerprint();
        return $db->fetchRow(
            $db->select()
                ->from('table.votemini_record')
                ->where(
                    'vote_id = ? AND ip_hash = ? AND ua_hash = ?',
                    $voteId,
                    $ipHash,
                    $uaHash
                )
                ->limit(1)
        );
    }

    /**
     * 当前投票人标识：登录用户按 UID，游客按 Cookie 令牌加盐哈希
     *
     * @param bool $issueCookie 游客令牌缺失时是否由服务端下发 HttpOnly Cookie
     */
    public static function currentVoterKey(bool $issueCookie = false): ?string
    {
        $user = User::alloc();
        if ($user->hasLogin()) {
            return 'u:' . (int) $user->uid;
        }

        $guestToken = self::sanitizeGuestToken((string) ($_COOKIE[self::GUEST_COOKIE] ?? ''));
        if ($guestToken === '' && $issueCookie) {
            $guestToken = self::issueGuestToken();
        }
        if ($guestToken === '') {
            return null;
        }

        return self::guestVoterKey($guestToken);
    }

    /**
     * 生成游客令牌并通过 HttpOnly Cookie 下发
     */
    public static function issueGuestToken(): string
    {
        $token = bin2hex(random_bytes(16));
        setcookie(self::GUEST_COOKIE, $token, [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => Request::getInstance()->isSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        /** 当前请求后续渲染直接复用新令牌，无需等待浏览器回传 */
        $_COOKIE[self::GUEST_COOKIE] = $token;

        return $token;
    }

    /**
     * 生成游客标识：仅由 Cookie 令牌加盐哈希，不受 IP / UA 变化影响
     */
    public static function guestVoterKey(string $guestToken): string
    {
        $salt = (string) Options::alloc()->secret;
        return 'g:' . hash_hmac('sha256', $guestToken, $salt);
    }

    /**
     * 旧版游客标识（IP 哈希 + UA 哈希 + Cookie 令牌），仅用于兼容升级前的记录
     */
    public static function legacyGuestVoterKey(string $guestToken, string $ip, string $userAgent): string
    {
        $ipHash = hash('sha256', $ip);
        $uaHash = hash('sha256', $userAgent);
        return 'g:' . hash('sha256', $ipHash . '|' . $uaHash . '|' . $guestToken);
    }

    /**
     * 游客设备指纹：IP 与 UA 分别用站点密钥加盐哈希（不存储原始 IP / UA）
     *
     * @return array{0:string,1:string}
     */
    public static function guestFingerprint(): array
    {
        $request = Request::getInstance();
        $salt = (string) Options::alloc()->secret;
        return [
            hash_hmac('sha256', $request->getIp(), $salt),
            hash_hmac('sha256', (string) $request->getAgent(), $salt),
        ];
    }

    /**
     * 校验游客令牌格式
     */
    public static function sanitizeGuestToken(?string $token): string
    {
        $token = trim((string) $token);
        return preg_match('/^[A-Za-z0-9_-]{16,64}$/', $token) ? $token : '';
    }

    /**
     * 解析后台 datetime-local 截止日期（按站点时区）
     */
    public static function parseDeadline(string $input): int
    {
        $input = trim($input);
        if ($input === '') {
            return 0;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2})?$/', $input)) {
            throw new \InvalidArgumentException('截止日期格式无效');
        }

        $offset = (int) Options::alloc()->timezone;
        $sign = $offset >= 0 ? '+' : '-';
        $abs = abs($offset);
        $timezone = sprintf('%s%02d:%02d', $sign, intdiv($abs, 3600), intdiv($abs % 3600, 60));
        $timestamp = strtotime($input . $timezone);
        if ($timestamp === false) {
            throw new \InvalidArgumentException('截止日期格式无效');
        }
        if ($timestamp <= time()) {
            throw new \InvalidArgumentException('截止日期必须晚于当前时间');
        }

        return $timestamp;
    }

    /**
     * 多字节安全的字符串长度
     */
    private static function strLength(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }
}
