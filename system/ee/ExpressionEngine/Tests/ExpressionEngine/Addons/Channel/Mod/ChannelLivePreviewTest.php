<?php

use ExpressionEngine\Service\LivePreview\LivePreviewToken;
use ExpressionEngine\Service\LivePreview\PreviewOrigin;

require_once __DIR__ . '/ChannelTestBase.php';

class ChannelLivePreviewTest extends ChannelTestBase
{
    protected function setUp(): void
    {
        parent::setUp();
        unset($_SERVER['HTTP_AUTHORIZATION']);
        unset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
        unset($_SERVER['HTTP_EE_LIVE_PREVIEW_TOKEN']);
        unset($_SERVER['REDIRECT_HTTP_EE_LIVE_PREVIEW_TOKEN']);
        ee()->session->set_userdata('session_id', 'test-session');
        $this->setDbRows([
            [
                'entry_id' => 3,
                'channel_id' => 1,
                'author_id' => 1
            ]
        ]);
    }

    private function issuePreviewToken(array $overrides = [], ?int $ttl = null): string
    {
        $defaults = [
            'member_id' => 1,
            'channel_id' => 1,
            'entry_id' => 3,
            'site_id' => 1,
            'origin' => 'http://localhost',
            'return' => 'http://localhost/return'
        ];

        $data = array_merge($defaults, $overrides);

        return ee('LivePreviewToken')->issue(
            (int) $data['member_id'],
            (int) $data['channel_id'],
            isset($data['entry_id']) ? (int) $data['entry_id'] : null,
            $data['origin'],
            $data['return'],
            $ttl,
            (int) $data['site_id']
        );
    }

    private function setPreviewTokenHeader(?string $token): void
    {
        if (empty($token)) {
            unset($_SERVER['HTTP_AUTHORIZATION']);
            unset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
            return;
        }

        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
    }

    private function setPreviewTokenCompatibilityHeader(?string $token): void
    {
        if (empty($token)) {
            unset($_SERVER['HTTP_EE_LIVE_PREVIEW_TOKEN']);
            unset($_SERVER['REDIRECT_HTTP_EE_LIVE_PREVIEW_TOKEN']);
            return;
        }

        $_SERVER['HTTP_EE_LIVE_PREVIEW_TOKEN'] = $token;
    }

    public function testNoPreviewDataEarlyExit()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost';
        unset($_SERVER['HTTP_REFERER']);
        $this->setMock('LivePreview', new class { public function preview(){ return 'NO_DATA'; } public function hasEntryData(){ return false; } });
        // live_preview uses get_post/get and Request service
        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return rawurlencode(base64_encode('http://localhost')); } public function isEncrypted(){ return false; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} });
        $output = new class {
            public $last = null;
            public function show_user_error(...$args){
                $this->last = $args;
                return 'ERR';
            }
        };
        $this->setMock('output', $output);
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken(['entry_id' => null]));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());
        $out = $this->channel->live_preview();
        $this->assertIsString($out);
    }

    public function testLivePreviewRequiresPermission()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost';
        unset($_SERVER['HTTP_REFERER']);
        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return rawurlencode(base64_encode('http://localhost')); } public function isEncrypted(){ return false; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $output = new class {
            public $last = null;
            public function show_user_error(...$args){
                $this->last = $args;
                return 'ERR';
            }
        };
        $this->setMock('output', $output);
        $this->setMock('Permission', new class { public function can($k){ return false; } public function isSuperAdmin(){ return false; } public function hasAny(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken());
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertFalse($livePreview->called);
        $this->assertSame('ERR', $out);
    }

    public function testLivePreviewRequiresToken()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost';
        unset($_SERVER['HTTP_REFERER']);
        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return rawurlencode(base64_encode('http://localhost')); } public function isEncrypted(){ return false; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $output = new class {
            public $last = null;
            public function show_user_error(...$args){
                $this->last = $args;
                return 'ERR';
            }
        };
        $this->setMock('output', $output);
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader(null);
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertFalse($livePreview->called);
        $this->assertSame('ERR', $out);
    }

    public function testLivePreviewAllowsValidToken()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost';
        unset($_SERVER['HTTP_REFERER']);
        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return rawurlencode(base64_encode('http://localhost')); } public function isEncrypted(){ return false; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $output = new class {
            public $last = null;
            public function show_user_error(...$args){
                $this->last = $args;
                return 'ERR';
            }
        };
        $this->setMock('output', $output);
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken());
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertTrue($livePreview->called, 'unexpected error: ' . json_encode($output->last));
        $this->assertSame('PREVIEW', $out);
    }

    public function testLivePreviewAllowsValidTokenFromCompatibilityHeader()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost';
        unset($_SERVER['HTTP_REFERER']);
        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return rawurlencode(base64_encode('http://localhost')); } public function isEncrypted(){ return false; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $output = new class {
            public $last = null;
            public function show_user_error(...$args){
                $this->last = $args;
                return 'ERR';
            }
        };
        $this->setMock('output', $output);
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $token = $this->issuePreviewToken();
        $this->setPreviewTokenHeader(null);
        $this->setPreviewTokenCompatibilityHeader($token);
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertTrue($livePreview->called, 'unexpected error: ' . json_encode($output->last));
        $this->assertSame('PREVIEW', $out);
    }

    public function testLivePreviewRejectsEntryIdWhenTokenHasNone()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost';
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return rawurlencode(base64_encode('http://localhost')); } public function isEncrypted(){ return false; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken(['entry_id' => null]));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertFalse($livePreview->called);
        $this->assertSame('ERR', $out);
    }

    public function testLivePreviewRejectsMissingEntryIdWhenTokenHasOne()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost';
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return rawurlencode(base64_encode('http://localhost')); } public function isEncrypted(){ return false; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken());
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertFalse($livePreview->called);
        $this->assertSame('ERR', $out);
    }

    public function testLivePreviewRejectsMismatchedOriginAndFrom()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost';
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class {
            public function get($k){
                if ($k === 'from') { return rawurlencode(base64_encode('http://evil.test')); }
                return rawurlencode(base64_encode('http://localhost'));
            }
            public function isEncrypted(){ return false; }
            public function method(){ return 'POST'; }
        });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken(['origin' => 'http://evil.test']));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertFalse($livePreview->called);
        $this->assertSame('ERR', $out);
    }

    public function testLivePreviewAllowsRefererWhenNoOrigin()
    {
        unset($_SERVER['HTTP_ORIGIN']);
        $_SERVER['HTTP_REFERER'] = 'http://localhost/some/page';

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class {
            public function get($k){ return null; }
            public function isEncrypted(){ return false; }
            public function method(){ return 'POST'; }
        });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken(['origin' => 'http://localhost/some/page']));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertTrue($livePreview->called);
        $this->assertSame('PREVIEW', $out);
    }

    public function testLivePreviewAllowsFromWhenNoOriginOrReferer()
    {
        unset($_SERVER['HTTP_ORIGIN']);
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class {
            public function get($k){
                if ($k === 'from') { return rawurlencode(base64_encode('http://localhost')); }
                return null;
            }
            public function isEncrypted(){ return false; }
            public function method(){ return 'POST'; }
        });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken());
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertTrue($livePreview->called);
        $this->assertSame('PREVIEW', $out);
    }

    public function testLivePreviewAllowsReturnFallbackWhenNoHeadersOrFrom()
    {
        unset($_SERVER['HTTP_ORIGIN']);
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class {
            public function get($k){ return null; }
            public function isEncrypted(){ return false; }
            public function method(){ return 'POST'; }
        });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken(['origin' => 'http://localhost/return']));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertTrue($livePreview->called);
        $this->assertSame('PREVIEW', $out);
    }

    public function testLivePreviewRejectsDisallowedOrigin()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://evil.test';
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://evil.test/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class {
            public function get($k){ return rawurlencode(base64_encode('http://evil.test')); }
            public function isEncrypted(){ return false; }
            public function method(){ return 'POST'; }
        });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken(['origin' => 'http://evil.test']));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertFalse($livePreview->called);
        $this->assertSame('ERR', $out);
    }

    public function testLivePreviewAllowsPortInAllowedOrigins()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost:8080';
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost:8080/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class {
            public function get($k){
                if ($k === 'from') { return rawurlencode(base64_encode('http://localhost:8080')); }
                return null;
            }
            public function isEncrypted(){ return false; }
            public function method(){ return 'POST'; }
        });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost:8080/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken([
            'origin' => 'http://localhost:8080',
            'return' => 'http://localhost:8080/return'
        ]));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertTrue($livePreview->called);
        $this->assertSame('PREVIEW', $out);
    }

    public function testLivePreviewRejectsExpiredToken()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost';
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return rawurlencode(base64_encode('http://localhost')); } public function isEncrypted(){ return false; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken([], -120));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertFalse($livePreview->called);
        $this->assertSame('ERR', $out);
    }

    public function testLivePreviewRejectsTokenMemberMismatch()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost';
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return rawurlencode(base64_encode('http://localhost')); } public function isEncrypted(){ return false; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken(['member_id' => 2]));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertFalse($livePreview->called);
        $this->assertSame('ERR', $out);
    }

    public function testLivePreviewRejectsTokenChannelMismatch()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost';
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return rawurlencode(base64_encode('http://localhost')); } public function isEncrypted(){ return false; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken(['channel_id' => 2]));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertFalse($livePreview->called);
        $this->assertSame('ERR', $out);
    }

    public function testLivePreviewRejectsTokenEntryMismatch()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost';
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return rawurlencode(base64_encode('http://localhost')); } public function isEncrypted(){ return false; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken(['entry_id' => 4]));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertFalse($livePreview->called);
        $this->assertSame('ERR', $out);
    }

    public function testLivePreviewRejectsChannelIdMismatch()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost';
        unset($_SERVER['HTTP_REFERER']);
        $this->setDbRows([
            [
                'entry_id' => 3,
                'channel_id' => 2,
                'author_id' => 1
            ]
        ]);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return rawurlencode(base64_encode('http://localhost')); } public function isEncrypted(){ return false; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken());
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertFalse($livePreview->called);
        $this->assertSame('ERR', $out);
    }

    public function testLivePreviewRejectsUnknownEntryId()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost';
        unset($_SERVER['HTTP_REFERER']);
        $this->setDbRows([]);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 999; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return rawurlencode(base64_encode('http://localhost')); } public function isEncrypted(){ return false; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken(['entry_id' => 999]));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertFalse($livePreview->called);
        $this->assertSame('ERR', $out);
    }

    public function testLivePreviewAllowsAllowedPreviewDomainsOverride()
    {
        $_SERVER['HTTP_ORIGIN'] = 'https://preview.example.test';
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('https://preview.example.test/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return null; } public function isEncrypted(){ return true; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ if ($k === 'allowed_preview_domains') { return ['preview.example.test']; } return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken([
            'origin' => 'https://preview.example.test',
            'return' => 'https://preview.example.test/return'
        ]));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertTrue($livePreview->called);
        $this->assertSame('PREVIEW', $out);
    }

    public function testLivePreviewAllowsHttpsOriginWhenConfiguredHttp()
    {
        $_SERVER['HTTP_ORIGIN'] = 'https://localhost';
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('https://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return null; } public function isEncrypted(){ return true; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken([
            'origin' => 'https://localhost',
            'return' => 'https://localhost/return'
        ]));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertTrue($livePreview->called);
        $this->assertSame('PREVIEW', $out);
    }

    public function testLivePreviewAllowsHttpsRefererWhenNoOrigin()
    {
        unset($_SERVER['HTTP_ORIGIN']);
        $_SERVER['HTTP_REFERER'] = 'https://localhost/some/page';

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('https://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return null; } public function isEncrypted(){ return true; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken([
            'origin' => 'https://localhost/some/page',
            'return' => 'https://localhost/return'
        ]));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertTrue($livePreview->called);
        $this->assertSame('PREVIEW', $out);
    }

    public function testLivePreviewAllowsLoopbackAliasWhenLocalhostAllowed()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://127.0.0.1';
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://127.0.0.1/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return rawurlencode(base64_encode('http://127.0.0.1')); } public function isEncrypted(){ return false; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://localhost/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken([
            'origin' => 'http://127.0.0.1',
            'return' => 'http://127.0.0.1/return'
        ]));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertTrue($livePreview->called);
        $this->assertSame('PREVIEW', $out);
    }

    public function testLivePreviewAllowsLocalhostWhenLoopbackAllowed()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://localhost';
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if ($k==='return'){ return rawurlencode(base64_encode('http://localhost/return')); } if ($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class { public function get($k){ return rawurlencode(base64_encode('http://localhost')); } public function isEncrypted(){ return false; } public function method(){ return 'POST'; } });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://127.0.0.1/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken([
            'origin' => 'http://localhost',
            'return' => 'http://localhost/return'
        ]));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertTrue($livePreview->called);
        $this->assertSame('PREVIEW', $out);
    }

    public function testLivePreviewAllowsIpv6OriginWhenConfiguredWithPort()
    {
        $_SERVER['HTTP_ORIGIN'] = 'http://[::1]:8080';
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview() { $this->called = true; return 'PREVIEW'; }
            public function hasEntryData(){ return false; }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k){ if ($k === 'entry_id') { return 3; } if ($k === 'channel_id') { return 1; } return null; }
            public function get($k){ if($k==='return'){ return rawurlencode(base64_encode('http://[::1]:8080/return')); } if($k==='prefer_system_preview'){ return 'n'; } return null; }
        });
        $this->setMock('Request', new class {
            public function get($k){
                if ($k === 'from') { return rawurlencode(base64_encode('http://[::1]:8080')); }
                return null;
            }
            public function isEncrypted(){ return false; }
            public function method(){ return 'POST'; }
        });
        $this->setMock('Model', new class { public function get($m){ return new class { public function filter(){ return $this; } public function all(){ return new class { public function pluck($k){ return ['http://[::1]:8080/']; } }; } }; } });
        $this->setMock('Config', new class { public function getFile(){ return new class { public function get($k){ return []; } }; } });
        $this->setMock('lang', new class { public function load($k){} public function line($k){ return $k; } });
        $this->setMock('output', new class { public function show_user_error(){ return 'ERR'; } });
        $this->setMock('Permission', new class { public function can($k){ return true; } public function isSuperAdmin(){ return false; } });
        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken([
            'origin' => 'http://[::1]:8080',
            'return' => 'http://[::1]:8080/return'
        ]));
        $this->setMock('config', (function(){ $c = new FakeConfig(); $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1; return $c; })());

        $out = $this->channel->live_preview();

        $this->assertTrue($livePreview->called);
        $this->assertSame('PREVIEW', $out);
    }

    /**
     * @dataProvider originPortCases
     */
    public function testLivePreviewNormalizesDefaultPortsAndEnforcesConfiguredOrigins(
        string $configuredUrl,
        string $issuedOrigin,
        string $requestOrigin,
        ?string $fromOrigin,
        bool $isEncrypted,
        bool $expectedAllowed
    ) {
        $_SERVER['HTTP_ORIGIN'] = $requestOrigin;
        unset($_SERVER['HTTP_REFERER']);

        $livePreview = new class {
            public $called = false;
            public function preview()
            {
                $this->called = true;
                return 'PREVIEW';
            }
            public function hasEntryData()
            {
                return false;
            }
        };
        $this->setMock('LivePreview', $livePreview);

        $returnUrl = rtrim($requestOrigin, '/') . '/return';
        $this->setMock('input', new class($returnUrl) {
            private $returnUrl;
            public function __construct(string $returnUrl)
            {
                $this->returnUrl = $returnUrl;
            }
            public function get_post($k)
            {
                if ($k === 'entry_id') {
                    return 3;
                }
                if ($k === 'channel_id') {
                    return 1;
                }
                return null;
            }
            public function get($k)
            {
                if ($k === 'return') {
                    return rawurlencode(base64_encode($this->returnUrl));
                }
                if ($k === 'prefer_system_preview') {
                    return 'n';
                }
                return null;
            }
        });

        $encodedFrom = $fromOrigin !== null ? rawurlencode(base64_encode($fromOrigin)) : null;
        $this->setMock('Request', new class($encodedFrom, $isEncrypted) {
            private $encodedFrom;
            private $isEncrypted;
            public function __construct(?string $encodedFrom, bool $isEncrypted)
            {
                $this->encodedFrom = $encodedFrom;
                $this->isEncrypted = $isEncrypted;
            }
            public function get($k)
            {
                if ($k === 'from') {
                    return $this->encodedFrom;
                }
                return null;
            }
            public function isEncrypted()
            {
                return $this->isEncrypted;
            }
            public function method()
            {
                return 'POST';
            }
        });

        $this->setMock('Model', new class($configuredUrl) {
            private $configuredUrl;
            public function __construct(string $configuredUrl)
            {
                $this->configuredUrl = $configuredUrl;
            }
            public function get($m)
            {
                $url = $this->configuredUrl;
                return new class($url) {
                    private $url;
                    public function __construct(string $url)
                    {
                        $this->url = $url;
                    }
                    public function filter()
                    {
                        return $this;
                    }
                    public function all()
                    {
                        $url = $this->url;
                        return new class($url) {
                            private $url;
                            public function __construct(string $url)
                            {
                                $this->url = $url;
                            }
                            public function pluck($k)
                            {
                                return [$this->url];
                            }
                        };
                    }
                };
            }
        });

        $this->setMock('Config', new class {
            public function getFile()
            {
                return new class {
                    public function get($k)
                    {
                        return [];
                    }
                };
            }
        });
        $this->setMock('lang', new class {
            public function load($k)
            {
            }
            public function line($k)
            {
                return $k;
            }
        });
        $output = new class {
            public $last = null;
            public function show_user_error(...$args)
            {
                $this->last = $args;
                return 'ERR';
            }
        };
        $this->setMock('output', $output);
        $this->setMock('Permission', new class {
            public function can($k)
            {
                return true;
            }
            public function isSuperAdmin()
            {
                return false;
            }
        });

        ee()->session->set_userdata('member_id', 1);
        $this->setPreviewTokenHeader($this->issuePreviewToken([
            'origin' => $issuedOrigin,
            'return' => $returnUrl,
        ]));
        $this->setMock('config', (function () {
            $c = new FakeConfig();
            $c->items['cp_url'] = 'http://localhost/admin.php';
            $c->items['site_id'] = 1;
            return $c;
        })());

        $out = $this->channel->live_preview();

        if ($expectedAllowed) {
            $this->assertTrue($livePreview->called, 'unexpected error: ' . json_encode($output->last));
            $this->assertSame('PREVIEW', $out);
        } else {
            $this->assertFalse($livePreview->called);
            $this->assertSame('ERR', $out);
            $this->assertSame('preview_domain_error_instructions', $output->last[1] ?? null);
        }
    }

    public static function originPortCases(): array
    {
        return [
            'explicit 443 configured, omitted 443 requested' => [
                'https://example.test:443/',
                'https://example.test:443',
                'https://example.test',
                'https://example.test:443',
                true,
                true,
            ],
            'omitted 443 configured, explicit 443 requested' => [
                'https://example.test/',
                'https://example.test',
                'https://example.test:443',
                'https://example.test',
                true,
                true,
            ],
            'explicit 80 configured, omitted 80 requested' => [
                'http://example.test:80/',
                'http://example.test:80',
                'http://example.test',
                'http://example.test:80',
                false,
                true,
            ],
            'omitted 80 configured, explicit 80 requested' => [
                'http://example.test/',
                'http://example.test',
                'http://example.test:80',
                'http://example.test',
                false,
                true,
            ],
            'configured 8443 matches explicit 8443' => [
                'https://example.test:8443/',
                'https://example.test:8443',
                'https://example.test:8443',
                'https://example.test:8443',
                true,
                true,
            ],
            'configured 8443 rejects omitted port' => [
                'https://example.test:8443/',
                'https://example.test',
                'https://example.test',
                'https://example.test',
                true,
                false,
            ],
            'configured 443 on https rejects http without port' => [
                'https://example.test:443/',
                'http://example.test',
                'http://example.test',
                'http://example.test',
                false,
                false,
            ],
            'ipv6 default http port normalized' => [
                'http://[::1]:80/',
                'http://[::1]:80',
                'http://[::1]',
                'http://[::1]:80',
                false,
                true,
            ],
            'ipv6 nondefault port mismatch rejected' => [
                'http://[::1]:8080/',
                'http://[::1]:8081',
                'http://[::1]:8081',
                'http://[::1]:8081',
                false,
                false,
            ],
            'unconfigured host rejected' => [
                'https://example.test:443/',
                'https://unconfigured.test',
                'https://unconfigured.test',
                'https://unconfigured.test',
                true,
                false,
            ],
        ];
    }

    public function testPreviewOriginNormalizeHandlesEdgeCases()
    {
        $this->setMock('Request', new class {
            public function isEncrypted()
            {
                return true;
            }
        });

        $this->assertSame('https://example.test', PreviewOrigin::normalize('HTTPS://Example.Test:443/path?a=1'));
        $this->assertSame('http://example.test', PreviewOrigin::normalize('http://example.test:80/index.php'));
        $this->assertSame('https://example.test:8443', PreviewOrigin::normalize('https://example.test:8443/'));
        $this->assertSame('https://[::1]', PreviewOrigin::normalize('https://[::1]:443/'));
        $this->assertSame('https://example.test', PreviewOrigin::normalize('//example.test:443/'));
        $this->assertNull(PreviewOrigin::normalize('ftp://example.test'));
        $this->assertNull(PreviewOrigin::normalize('   '));
        $this->assertNull(PreviewOrigin::normalize(null));
    }

    /**
     * @dataProvider memberRoleCases
     */
    public function testValidateAndResolveMemberPreservesPrimaryAndAdditionalRolesWithoutSession(int $primaryRoleId, bool $isSuperAdmin)
    {
        $issuerSession = new class {
            public function userdata($key, $default = false)
            {
                return $key === 'session_id' ? 'cp-session' : $default;
            }
        };
        $frontendSession = new class {
            public $cookies_exist = false;
            public function userdata($key, $default = false)
            {
                return $default;
            }
        };
        $this->setMock('session', $frontendSession);

        $member = $this->makeFakeMember(
            $primaryRoleId,
            $isSuperAdmin ? 'Super Admin' : 'Publisher',
            [6 => 'Editors'],
            ['can_create_entries_channel_id_4' => 1]
        );
        $model = new class($member) {
            public $requestedMemberId = null;
            public $requestedWith = [];
            private $member;
            public function __construct($member)
            {
                $this->member = $member;
            }
            public function get($model, $id = null)
            {
                if ($model === 'Member') {
                    $this->requestedMemberId = $id;
                }
                return $this;
            }
            public function with(...$relations)
            {
                $this->requestedWith = $relations;
                return $this;
            }
            public function first()
            {
                return $this->member;
            }
        };
        $this->setMock('Model', $model);

        $signer = new class {
            public function sign($data, $key = null, $algo = 'sha256')
            {
                return hash_hmac($algo, $data, $key);
            }
        };
        $token = (new LivePreviewToken($issuerSession, $signer, 'preview-fixture-key'))
            ->issue(3, 4, null, 'https://example.test:443', null, null, 2);

        $resolved = (new LivePreviewToken($frontendSession, $signer, 'preview-fixture-key'))
            ->validateAndResolveMember($token, 4, null, 'https://example.test', null, 2);

        $this->assertIsArray($resolved);
        $this->assertSame(3, $model->requestedMemberId);
        $this->assertSame(['Roles', 'PrimaryRole'], $model->requestedWith);
        $this->assertSame(2, $member->lastPermissionsSiteId);
        $this->assertSame(3, $resolved['member_id']);
        $this->assertSame($isSuperAdmin, $resolved['permission']->isSuperAdmin());
        $this->assertTrue($resolved['permission']->hasRole($primaryRoleId));
        $this->assertTrue($resolved['permission']->hasRole(6));
        $this->assertTrue($resolved['permission']->can('create_entries_channel_id_4'));
        $this->assertSame($isSuperAdmin, $resolved['permission']->can('create_entries_channel_id_5'));
    }

    public static function memberRoleCases(): array
    {
        return [
            'primary Super Admin with secondary Editor' => [1, true],
            'primary Publisher with secondary Editor' => [7, false],
        ];
    }

    public function testValidateAndResolveMemberRejectsMemberWithoutPrimaryRole()
    {
        $issuerSession = new class {
            public function userdata($key, $default = false)
            {
                return $key === 'session_id' ? 'cp-session' : $default;
            }
        };
        $frontendSession = new class {
            public $cookies_exist = false;
            public function userdata($key, $default = false)
            {
                return $default;
            }
        };
        $this->setMock('session', $frontendSession);

        $member = new class {
            public $PrimaryRole = null;
            public $Roles;
            public function __construct()
            {
                $this->Roles = new class {
                    public function getDictionary($k, $v)
                    {
                        return [6 => 'Editors'];
                    }
                };
            }
            public function getPermissions()
            {
                return [];
            }
        };
        $this->setMock('Model', new class($member) {
            private $member;
            public function __construct($member)
            {
                $this->member = $member;
            }
            public function get($model, $id = null)
            {
                return $this;
            }
            public function with(...$relations)
            {
                return $this;
            }
            public function first()
            {
                return $this->member;
            }
        });

        $signer = new class {
            public function sign($data, $key = null, $algo = 'sha256')
            {
                return hash_hmac($algo, $data, $key);
            }
        };
        $token = (new LivePreviewToken($issuerSession, $signer, 'preview-fixture-key'))
            ->issue(3, 4, null, null, null, null, 1);

        $resolved = (new LivePreviewToken($frontendSession, $signer, 'preview-fixture-key'))
            ->validateAndResolveMember($token, 4, null, null, null, 1);

        $this->assertNull($resolved);
    }

    /**
     * @dataProvider cookielessPreviewRoleCases
     */
    public function testLivePreviewWithoutSessionCookieHonorsPrimaryRoleAndChannelPermissions(
        int $primaryRoleId,
        string $primaryRoleName,
        array $permissions,
        bool $expectedAllowed
    ) {
        $_SERVER['HTTP_ORIGIN'] = 'https://example.test';
        unset($_SERVER['HTTP_REFERER']);

        $token = $this->issuePreviewToken([
            'member_id' => 3,
            'channel_id' => 1,
            'entry_id' => 3,
            'site_id' => 1,
            'origin' => 'https://example.test:443',
            'return' => 'https://example.test/return',
        ]);

        // Simulate a frontend preview request with no CP session cookie.
        ee()->session->set_userdata('member_id', 0);
        ee()->session->set_userdata('session_id', '');
        $this->setPreviewTokenHeader($token);

        $livePreview = new class {
            public $called = false;
            public function preview()
            {
                $this->called = true;
                return 'PREVIEW';
            }
            public function hasEntryData()
            {
                return false;
            }
        };
        $this->setMock('LivePreview', $livePreview);

        $this->setMock('input', new class {
            public function get_post($k)
            {
                if ($k === 'entry_id') {
                    return 3;
                }
                if ($k === 'channel_id') {
                    return 1;
                }
                return null;
            }
            public function get($k)
            {
                if ($k === 'return') {
                    return rawurlencode(base64_encode('https://example.test/return'));
                }
                if ($k === 'prefer_system_preview') {
                    return 'n';
                }
                return null;
            }
        });
        $this->setMock('Request', new class {
            public function get($k)
            {
                if ($k === 'from') {
                    return rawurlencode(base64_encode('https://example.test:443'));
                }
                return null;
            }
            public function isEncrypted()
            {
                return true;
            }
            public function method()
            {
                return 'POST';
            }
        });

        $member = $this->makeFakeMember($primaryRoleId, $primaryRoleName, [6 => 'Editors'], $permissions);
        $this->setMock('Model', new class($member) {
            private $member;
            public function __construct($member)
            {
                $this->member = $member;
            }
            public function get($model, $id = null)
            {
                if ($model === 'Member') {
                    $member = $this->member;
                    return new class($member) {
                        private $member;
                        public function __construct($member)
                        {
                            $this->member = $member;
                        }
                        public function with(...$relations)
                        {
                            return $this;
                        }
                        public function first()
                        {
                            return $this->member;
                        }
                    };
                }
                return new class {
                    public function filter()
                    {
                        return $this;
                    }
                    public function all()
                    {
                        return new class {
                            public function pluck($k)
                            {
                                return ['https://example.test:443/'];
                            }
                        };
                    }
                };
            }
        });

        $this->setMock('Config', new class {
            public function getFile()
            {
                return new class {
                    public function get($k)
                    {
                        return [];
                    }
                };
            }
        });
        $this->setMock('lang', new class {
            public function load($k)
            {
            }
            public function line($k)
            {
                return $k;
            }
        });
        $output = new class {
            public $last = null;
            public function show_user_error(...$args)
            {
                $this->last = $args;
                return 'ERR';
            }
        };
        $this->setMock('output', $output);
        $this->setMock('config', (function () {
            $c = new FakeConfig();
            $c->items['cp_url'] = 'https://example.test:443/admin.php';
            $c->items['site_id'] = 1;
            return $c;
        })());

        $out = $this->channel->live_preview();

        if ($expectedAllowed) {
            $this->assertTrue($livePreview->called, 'unexpected error: ' . json_encode($output->last));
            $this->assertSame('PREVIEW', $out);
        } else {
            $this->assertFalse($livePreview->called);
            $this->assertSame('ERR', $out);
            $this->assertSame('unauthorized_to_edit', $output->last[1] ?? null);
        }
    }

    public static function cookielessPreviewRoleCases(): array
    {
        return [
            'primary Super Admin with secondary Editor renders preview' => [
                1,
                'Super Admin',
                [],
                true,
            ],
            'non-admin lacking channel permission is denied' => [
                7,
                'Publisher',
                ['can_edit_other_entries_channel_id_2' => 1],
                false,
            ],
            'non-admin with required channel permission renders preview' => [
                7,
                'Publisher',
                ['can_edit_other_entries_channel_id_1' => 1],
                true,
            ],
        ];
    }

    private function makeFakeMember(int $primaryRoleId, string $primaryRoleName, array $additionalRoles, array $permissions)
    {
        return new class($primaryRoleId, $primaryRoleName, $additionalRoles, $permissions) {
            public $PrimaryRole;
            public $Roles;
            public $lastPermissionsSiteId = null;
            private $permissions;

            public function __construct(int $primaryRoleId, string $primaryRoleName, array $additionalRoles, array $permissions)
            {
                $this->permissions = $permissions;
                $this->PrimaryRole = new class($primaryRoleId, $primaryRoleName) {
                    public $name;
                    private $id;
                    public function __construct(int $id, string $name)
                    {
                        $this->id = $id;
                        $this->name = $name;
                    }
                    public function getId()
                    {
                        return $this->id;
                    }
                };
                $this->Roles = new class($additionalRoles) {
                    private $roles;
                    public function __construct(array $roles)
                    {
                        $this->roles = $roles;
                    }
                    public function getDictionary($k, $v)
                    {
                        return $this->roles;
                    }
                };
            }

            public function getPermissions()
            {
                return $this->permissions;
            }

            public function getPermissionsForSite($siteId)
            {
                $this->lastPermissionsSiteId = $siteId;
                return $this->permissions;
            }
        };
    }
}
