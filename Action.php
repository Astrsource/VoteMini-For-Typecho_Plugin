<?php
declare(strict_types=1);

namespace TypechoPlugin\VoteMini;

use Widget\Base;
use Widget\Notice;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 前台投票提交与后台管理动作
 */
class Action extends Base implements \Widget\ActionInterface
{
    /**
     * 动作入口
     */
    public function action()
    {
        $do = (string) $this->request->get('do', '');

        if ($do === 'vote') {
            $this->handleVote();
            return;
        }

        $this->user->pass('administrator');
        $this->security->protect();

        if ($do === 'create') {
            $this->handleCreate();
            return;
        }
        if ($do === 'delete') {
            $this->handleDelete();
            return;
        }
        if ($do === 'results') {
            $voteId = (int) $this->request->get('id', 0);
            $data = Vote::getResults($voteId);
            if ($data === null) {
                $this->jsonError('投票不存在');
            }
            $this->response->throwJson([
                'code' => 0,
                'data' => $data,
            ]);
            return;
        }

        $this->response->throwJson(['code' => 1, 'msg' => '未知操作']);
    }

    /**
     * 前台提交投票
     */
    private function handleVote(): void
    {
        if (!$this->request->isPost()) {
            $this->jsonError('非法请求');
        }

        $voteId = (int) $this->request->get('vote_id', 0);
        $selected = $this->request->get('selected', []);
        if (!is_array($selected)) {
            $selected = [$selected];
        }

        $token = (string) $this->request->get('_', '');
        if (!hash_equals($this->security->getToken('votemini'), $token)) {
            $this->jsonError('页面已过期，请刷新后重试');
        }

        $uid = $this->user->hasLogin() ? (int) $this->user->uid : 0;
        if ($uid === 0 && !Plugin::allowGuestVoting()) {
            $this->jsonError('仅登录用户可参与投票');
        }
        $voterKey = Vote::currentVoterKey();
        if ($voterKey === null) {
            $this->jsonError('缺少游客标识，请刷新后重试');
        }

        try {
            $result = Vote::submit($voteId, $selected, $voterKey, $uid);
            $this->response->throwJson([
                'code' => 0,
                'msg' => '投票成功',
                'data' => $result,
            ]);
        } catch (\InvalidArgumentException $e) {
            $payload = [
                'code' => 1,
                'msg' => $e->getMessage(),
            ];
            if ($e->getMessage() === '投票已结束') {
                $payload['expired'] = true;
            }
            $this->response->throwJson($payload);
        } catch (\Throwable $e) {
            $this->response->throwJson([
                'code' => 1,
                'msg' => '投票失败，请稍后重试',
            ]);
        }
    }

    /**
     * 后台创建投票
     */
    private function handleCreate(): void
    {
        try {
            $title = (string) $this->request->get('title', '');
            $type = (string) $this->request->get('type', Vote::TYPE_SINGLE);
            $deadlineInput = (string) $this->request->get('deadline', '');
            $optionsRaw = (string) $this->request->get('options', '');
            $options = preg_split('/\r\n|\r|\n/', $optionsRaw) ?: [];
            $deadline = Vote::parseDeadline($deadlineInput);
            $maxSelect = (int) $this->request->get('max_select', 0);

            $voteId = Vote::create($title, $type, $deadline, $options, $maxSelect);
            Notice::alloc()->set(
                sprintf('投票创建成功，ID：%d，短代码：[vote id="%d"]', $voteId, $voteId),
                'success'
            );
        } catch (\Throwable $e) {
            Notice::alloc()->set($e->getMessage(), 'error');
        }

        $this->response->goBack();
    }

    /**
     * 后台删除投票
     */
    private function handleDelete(): void
    {
        try {
            $voteId = (int) $this->request->get('id', 0);
            Vote::delete($voteId);
            Notice::alloc()->set('投票已删除', 'success');
        } catch (\Throwable $e) {
            Notice::alloc()->set($e->getMessage(), 'error');
        }

        $this->response->goBack();
    }

    /**
     * 输出 JSON 错误
     */
    private function jsonError(string $message): void
    {
        $this->response->throwJson([
            'code' => 1,
            'msg' => $message,
        ]);
    }
}
