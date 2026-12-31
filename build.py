"""build.py <en.json> <zh.json>: makes BloxentWords/words/<language>.php out of gaps.py and russian.py. Runs on Windows only, whose own table makes simplified signs."""
import json, os, re, sys, ctypes
from gaps import G, DE
from russian import R
sys.stdout.reconfigure(encoding='utf8')
en, zh = (json.load(open(p, encoding='utf8')) for p in sys.argv[1:3])
from gaps import N
en |= {'validation.' + k: ' '.join(re.findall(r':[a-z]+', v[1])) for k, v in N.items()}
def hans(s):
    f = ctypes.windll.kernel32.LCMapStringEx; b = ctypes.create_unicode_buffer(len(s) * 2 + 2)
    n = f('zh-CN', 0x02000000, s, len(s), b, len(b), None, None, 0); assert n; return b.value
SAY = [('伺服器', '服务器'), ('电子邮件', '电子邮件'), ('帐号', '账号'), ('帐户', '账户'), ('帐单', '账单'), ('连结', '链接'), ('档案', '文件'), ('讯息', '消息'), ('设定', '设置'), ('登入', '登录'), ('登出', '退出'), ('资讯', '信息'), ('预设', '默认'), ('支援', '支持'), ('重新整理', '刷新'), ('使用者', '用户'), ('萤幕', '屏幕'), ('网路', '网络'), ('程式', '程序'), ('字元', '字符'), ('栏位', '字段'), ('阵列', '数组'), ('布林', '布尔')]
def cn(s):
    s = hans(s)
    for a, b in SAY: s = s.replace(a, b)
    return s
full = {k: cn(v) for k, v in zh.items() if v and v != en.get(k)}
full |= {k: v[3] for k, v in G.items() if v[3]}
def hant(s):
    f = ctypes.windll.kernel32.LCMapStringEx; b = ctypes.create_unicode_buffer(len(s) * 2 + 2)
    assert f('zh-TW', 0x04000000, s, len(s), b, len(b), None, None, 0); return b.value
BACK = [('服务器', '伺服器'), ('账单', '帳單'), ('登录', '登入'), ('消息', '訊息'), ('信息', '資訊'), ('文件', '檔案'), ('默认', '預設'), ('设置', '設定'), ('用户', '使用者'), ('通过', '透過'), ('应用将', '應用程式將'), ('退款', '退款'), ('余额', '餘額')]
def tw(s):
    for a, b in BACK: s = s.replace(a, b)
    return hant(s)
packs = {'ar': {k: v[0] for k, v in G.items() if v[0]}, 'de': DE, 'es': {k: v[1] for k, v in G.items() if v[1]}, 'fr': {k: v[2] for k, v in G.items() if v[2]}, 'zh': {k: tw(v[3]) for k, v in G.items() if v[3]}, 'zh-simple': full, 'ru': R}
ph = lambda s: sorted(set(x.lower() for x in re.findall(r':([A-Za-z_]+)', s)))
for l, w in packs.items():
    for k, v in w.items():
        assert k in en, (l, k)
        if ph(v) != ph(en[k]): print('PLACE', l, k, en[k], '=>', v)
    if l in ('ru', 'zh-simple'): print(l, 'lacks', [k for k in en if en[k] and k not in w and not k.startswith('validation.custom')])
    q = lambda s: "'" + s.replace('\\', '\\\\').replace("'", "\\'") + "'"
    os.makedirs('BloxentWords/words', exist_ok=True)
    open(f'BloxentWords/words/{l}.php', 'w', encoding='utf8', newline='\n').write("<?php\n\nreturn [\n" + ''.join(f"    {q(k)} => {q(v)},\n" for k, v in w.items()) + "];\n")
    print(l, len(w))
print([packs['zh'][k] for k in list(packs['zh'])[:9]])
