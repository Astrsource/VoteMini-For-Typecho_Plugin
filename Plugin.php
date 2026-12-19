<?php
declare(strict_types=1);

namespace TypechoPlugin\VoteMini;

use Typecho\Common;
use Typecho\Plugin\Exception as PluginException;
use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Form\Element\Radio;
use Typecho\Widget\Helper\Layout;
use Utils\Helper;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * VoteMini 轻量投票插件
 *
 * 支持单选/多选（多选可设置最多可选数量）、截止日期；游客和登录用户均可投票；
 * 投票创建后不可编辑。
 *
 * @package VoteMini
 * @author Astrsource
 * @version 1.3.9
 * @link https://astrsource.com
 */
class Plugin implements PluginInterface
{
    public const VERSION = '1.3.9';
    public const PANEL = 'VoteMini/panel.php';

    /**
     * 激活插件
     */
    public static function activate()
    {
        Vote::install();

        Helper::addPanel(3, self::PANEL, _t('投票'), _t('创建和管理投票'), 'administrator');
        Helper::addAction('votemini-vote', 'VoteMini_Action');
        Helper::addAction('votemini-admin', 'VoteMini_Action');

        \Typecho\Plugin::factory('Widget_Abstract_Contents')->contentEx = [__CLASS__, 'parseShortcode'];
        \Typecho\Plugin::factory('Widget_Archive')->header = [__CLASS__, 'headerOutput'];
        \Typecho\Plugin::factory('Widget_Archive')->callHead = [__CLASS__, 'headerOutput'];
        \Typecho\Plugin::factory('Widget_Archive')->footer = [__CLASS__, 'footerOutput'];

        return _t('VoteMini 投票插件已启用，请前往「管理 → 投票」创建投票。');
    }

    /**
     * 禁用插件（按配置决定是否删除数据表）
     */
    public static function deactivate()
    {
        $dropData = '0';

        try {
            /** Typecho 以插件目录名作为配置键，需与实际目录名保持一致 */
            $dropData = (string) Options::alloc()->plugin(basename(__DIR__))->dropData;
        } catch (PluginException $e) {
            /** 尚未保存过插件配置时按默认“保留数据”处理 */
            $dropData = '0';
        }

        if ($dropData === '1') {
            Vote::dropTables();
        }

        Helper::removePanel(3, self::PANEL);
        Helper::removeAction('votemini-vote');
        Helper::removeAction('votemini-admin');

        return $dropData === '1'
            ? _t('VoteMini 投票插件已禁用，数据表已删除。')
            : _t('VoteMini 投票插件已禁用，投票数据已保留。');
    }

    /**
     * 插件配置页
     */
    public static function config(Form $form)
    {
        $layout = new Layout();
        $layout->html(
            '<p>' . _t('创建投票后，在文章或独立页面中插入短代码 <code>[vote id="投票ID"]</code> 即可显示投票卡片。') . '</p>'
            . '<p>' . _t('支持单选/多选（多选可设置最多可选数量，最少 2 项）与截止日期；投票创建后不可编辑；游客和登录用户均可投票。') . '</p>'
        );
        $form->addItem($layout);

        $ipFallback = new Radio(
            'ipFallback',
            [
                '1' => _t('开启（推荐）'),
                '0' => _t('关闭'),
            ],
            '1',
            _t('IP 兜底判重'),
            _t('开启后，未登录游客除 Cookie 令牌外，还会按“IP + UA”指纹补充判重：清理 Cookie 后无法重复投票，同一网络下不同设备/浏览器不受影响。')
        );
        $form->addInput($ipFallback);

        $allowGuest = new Radio(
            'allowGuest',
            [
                '1' => _t('允许（推荐）'),
                '0' => _t('仅登录用户可投票'),
            ],
            '1',
            _t('是否允许游客投票'),
            _t('关闭后，未登录访客只能查看投票结果，无法参与投票；已登录用户不受影响。')
        );
        $form->addInput($allowGuest);

        $danger = new Layout();
        $danger->html(
            '<div style="margin:10px 0 16px;padding:10px 12px;border:1px solid #f0b7b7;border-radius:4px;background:#fcf0f1;color:#d63638;font-weight:600;line-height:1.6;">'
            . _t('危险操作提示：开启“禁用时删除数据表”后，一旦禁用本插件，将永久删除全部投票、选项及投票记录数据表，数据无法恢复，请谨慎开启。')
            . '</div>'
        );
        $form->addItem($danger);

        $dropData = new Radio(
            'dropData',
            [
                '0' => _t('保留数据（推荐）'),
                '1' => '<span style="color:#d63638;font-weight:600;">' . _t('删除数据表（危险）') . '</span>',
            ],
            '0',
            _t('禁用插件时是否删除数据表'),
            _t('仅在禁用插件时生效；选择“删除数据表”将执行 DROP TABLE，删除全部投票数据。')
        );
        $form->addInput($dropData);
    }

    /**
     * 个人配置页
     */
    public static function personalConfig(Form $form)
    {
    }

    /**
     * 是否开启 IP 兜底判重（未保存过配置时默认开启）
     */
    public static function ipFallbackEnabled(): bool
    {
        try {
            $config = Options::alloc()->plugin(basename(__DIR__));
            return (string) ($config->ipFallback ?? '1') !== '0';
        } catch (PluginException $e) {
            return true;
        }
    }

    /**
     * 是否允许游客投票（未保存过配置时默认允许）
     */
    public static function allowGuestVoting(): bool
    {
        try {
            $config = Options::alloc()->plugin(basename(__DIR__));
            return (string) ($config->allowGuest ?? '1') !== '0';
        } catch (PluginException $e) {
            return true;
        }
    }

    /**
     * 解析 [vote id=数字] / [votemini id=数字] 短代码
     */
    public static function parseShortcode($content, $widget, $lastResult = null): string
    {
        $html = empty($lastResult) ? (string) $content : (string) $lastResult;
        if (stripos($html, '[vote') === false && stripos($html, '[votemini') === false) {
            return $html;
        }

        $placeholders = [];
        $html = preg_replace_callback(
            '#<(pre|code)\b[^>]*>.*?</\1>#is',
            static function (array $matches) use (&$placeholders): string {
                $key = '<!--VOTEMINI_CODE_' . count($placeholders) . '-->';
                $placeholders[$key] = $matches[0];
                return $key;
            },
            $html
        );

        $html = preg_replace_callback(
            '#(<p>\s*)?\[(?:vote|votemini)\s+id\s*=\s*["\']?(\d+)["\']?\s*\/?\](\s*</p>)?#i',
            static function (array $matches): string {
                return Vote::renderCard((int) $matches[2]);
            },
            $html
        );

        if (!empty($placeholders)) {
            $html = str_replace(array_keys($placeholders), array_values($placeholders), $html);
        }

        return (string) $html;
    }

    /**
     * 前台头部输出独立样式
     */
    public static function headerOutput($arg1 = null, $arg2 = null): void
    {
        $options = Options::alloc();
        $cssUrl = Common::url('usr/plugins/' . basename(__DIR__) . '/assets/vote.css?v=' . self::VERSION, $options->siteUrl);
        echo '<link rel="stylesheet" href="' . htmlspecialchars($cssUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . "\n";
    }

    /**
     * 前台页脚输出独立交互脚本
     */
    public static function footerOutput($archive = null): void
    {
        $options = Options::alloc();
        $scriptUrl = Common::url('usr/plugins/' . basename(__DIR__) . '/assets/vote.js?v=' . self::VERSION, $options->siteUrl);
        echo '<script src="' . htmlspecialchars($scriptUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></script>' . "\n";
    }
}
