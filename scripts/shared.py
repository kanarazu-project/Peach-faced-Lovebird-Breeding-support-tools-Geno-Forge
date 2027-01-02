"""検査が共用する道具（Python）。注釈の外し方・ファイルの写し・製品の PHP の決め方・件数の固定・組の分け方・終了コードの読み方・見分け方にかけてよい時間は、ここにだけ書く。
読み込み方: sys.path.insert(0, 'scripts'); import shared   （検査はどれも、リポジトリの直下で動かす）
使い方（ほかの言語の検査から）: python3 scripts/shared.py code <ファイル>…   注釈を外した中身を続けて出す／dictionaries   辞書のファイルの名前／lines   製品と試験の行数の合計
"""
import glob, os, re, shutil, signal, subprocess, sys, tempfile, time

def code_only(s):
    """注釈だけを空白にする（行の数は変えない）。文字列とテンプレートの中は残す: そこに書いた呼び出しも依存"""
    out, i, quote, last = [], 0, None, ''
    while i < len(s):
        c = s[i]
        if quote:
            if c == '\\': out.append(s[i:i + 2]); i += 2; continue
            if c == quote or (c == '\n' and quote != '`'): quote = None
            out.append(c); i += 1; continue
        if s.startswith('/*', i):
            j = s.find('*/', i); j = len(s) if j < 0 else j + 2; out.append('\n' * s.count('\n', i, j)); i = j; continue
        if s.startswith('//', i):
            j = s.find('\n', i); i = len(s) if j < 0 else j; continue
        if c == '/' and (last in '' or last in '(,=:[!&|?{};>'):   # 正規表現の字面: 中の引用符を文字列の始まりと読まない
            m = re.compile(r'/(?:\\.|\[(?:\\.|[^\]\\\n])*\]|[^/\\\[\n])+/').match(s, i)
            if m: out.append(m.group()); i = m.end(); last = '/'; continue
        if c in '\'"`': quote = c
        if not c.isspace(): last = c
        out.append(c); i += 1
    return ''.join(out)

def words_only(s, keep=False):
    """文字列・正規表現の中と注釈を空白にする。テンプレートの ${ } の中は式なので残す。keep: 注釈だけを空白にする（文字列の中に書いた呼び出しも依存）"""
    out, i, stack, last = [], 0, [], ''
    while i < len(s):
        c = s[i]
        if stack and stack[-1] == '`':
            if c == '\\': out.append(s[i:i + 2] if keep else '  '); i += 2; continue
            if s.startswith('${', i): stack.append('{'); out.append('${' if keep else ' ('); i += 2; last = '('; continue
            if c == '`': stack.pop(); last = 'x'
            out.append(c if keep or c == '\n' else ' '); i += 1; continue
        if s.startswith('/*', i) or s.startswith('//', i):
            j = s.find('*/', i) + 2 if s[i + 1] == '*' else s.find('\n', i); j = len(s) if j < i + 1 else j
            out.append(re.sub(r'[^\n]', ' ', s[i:j])); i = j; continue
        if c in '\'"' or c == '/' and (last in '' or last in '(,=:[!&|?{};>+' or re.search(r'\breturn\s*$', s[max(0, i - 10):i])):
            m = re.compile(r"'(?:\\.|[^'\\\n])*'" if c == "'" else r'"(?:\\.|[^"\\\n])*"' if c == '"' else r'/(?:\\.|\[(?:\\.|[^\]\\\n])*\]|[^/\\\[\n])+/[a-z]*').match(s, i)
            if m: out.append(m[0] if keep else '0' + ' ' * (len(m[0]) - 1)); i = m.end(); last = 'x'; continue
        if c == '`': stack.append('`'); out.append(c if keep else '0'); i += 1; continue
        if stack and c == '{': stack.append('{')
        elif stack and c == '}':
            stack.pop()
            if stack and stack[-1] == '`': out.append(c if keep else ')'); i += 1; continue
        if not c.isspace(): last = c
        out.append(c); i += 1
    return ''.join(out)

def is_comment(l):
    """行が、丸ごと注釈か"""
    return re.match(r'\s*(#|//|\*|/\*)', l) is not None
def records(text, path=''):
    """個体の記録の囲み（ssot-data:begin 〜 end の行）: (始まりの印の行, 終わりの印の行) の一覧。印は1行の注釈。閉じていない・二重に始まる・始まりの無い終わりは不合格"""
    out, start = [], None
    for n, l in enumerate(text.split('\n'), 1):
        for mark in re.findall(r'ssot-data:(begin|end)', l):
            if (mark == 'begin') != (start is None): raise SystemExit(f'NG   shared: {path}:{n}: 記録の囲みの印（ssot-data）が、始まりと終わりの対になっていない。直し方: ssot-data:begin と ssot-data:end の行を、記録の前と後ろに1つずつ書く')
            if mark == 'begin': start = n
            else: out.append((start, n)); start = None
    if start: raise SystemExit(f'NG   shared: {path}:{start}: 記録の囲みが閉じていない。直し方: 記録の終わりに ssot-data:end の行を書く')
    return out
def without_records(text, path=''):
    """個体の記録の囲みを空ける（行の数は変えない）"""
    lines = text.split('\n')
    for a, z in records(text, path): lines[a - 1] = lines[a - 1].split('ssot-data:begin')[0]; lines[a:z] = [''] * (z - a)
    return '\n'.join(lines)
def php_bare(s):
    """PHP の注釈（//・/* */・#）を空ける。どこが注釈かは PHP の字句解析に聞く"""
    code = '''foreach (token_get_all(stream_get_contents(STDIN)) as $t) echo !is_array($t) ? $t : (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? preg_replace("/[^\\n]/u", " ", $t[1]) : $t[1]);'''
    r = subprocess.run(['php', '-r', code], input=s, capture_output=True, text=True)
    if r.returncode: raise SystemExit('NG   shared: PHP の注釈を外せない: ' + (r.stderr or r.stdout)[:200])
    return r.stdout
def comments(path):
    """ファイルの注釈だけ（ほかは空白。文字の位置は変えない）"""
    s = open(path, encoding='utf-8').read(); rest = words_only(s, True) if path.endswith('.js') else php_bare(s)
    return ''.join(c if c == '\n' or c != r else ' ' for c, r in zip(s, rest))
def only(name, here, args):
    """検査 name に渡されたファイルの名前（呼んだ場所 here から見た道・絶対の道・./ の付く道）を、リポジトリの直下からの道にそろえる。無いファイルは不合格"""
    names = {os.path.relpath(os.path.join(here, a)) for a in args}; gone = sorted(n for n in names if not os.path.isfile(n))
    if gone: raise SystemExit('\n'.join(f'NG   {name}: 指定したファイルが無い: {n}' for n in gone))
    return names
def past(path, name):
    """表の、これまでの版の中身の全部。1つ前のコミットも取り出していない浅い写しでは、増えていないことを確かめられないので不合格"""
    git = lambda *a: subprocess.run(['git', *a], capture_output=True, text=True)
    if git('rev-parse', '--is-shallow-repository').stdout.strip() == 'true' and git('rev-parse', '-q', '--verify', 'HEAD~1').returncode: raise SystemExit(f'NG   {name}: 1つ前のコミットも取り出していないので、{path} が増えていないことを確かめられない（CI では fetch-depth: 0 で取り出せ）')
    seen = [git('show', f'{h}:{path}') for h in git('log', '--format=%H', '--', path).stdout.split()]
    return [r.stdout for r in seen if r.returncode == 0]
def bare(path, text=None):
    """ファイルの中身から注釈を外したもの（行の数は変えない）。文字列は残す"""
    s = open(path, encoding='utf-8').read() if text is None else text
    return words_only(s, True) if path.endswith('.js') else code_only(php_bare(s) if path.endswith('.php') else s)
def dictionaries():
    """辞書のファイル: lang.php の $dictionaries の鍵と、アプリ内 README の辞書。名前に lang が入るだけのファイルは、辞書と数えない"""
    r = subprocess.run(['php', '-r', 'require "page_data.php"; global $dictionaries; echo implode(" ", array_keys($dictionaries));'], capture_output=True, text=True)
    if r.returncode or not r.stdout.strip(): raise SystemExit('NG   shared: 辞書の一覧を読めない: ' + (r.stderr or r.stdout)[:200])
    return {*r.stdout.split(), 'readme_lang.php'}
def product():
    """製品の PHP（辞書と試験を除く）"""
    words = dictionaries(); return [p for p in sorted(glob.glob('*.php')) if p not in words and p != 'debug_test.php']
def page_js(path='index.php'):
    """ページに書いた JS（<script> の中）だけ。ほかの行は空の行にする（行の番号はそのまま）"""
    return re.sub(r'(?s)(\A|</script>).*?(<script>|\Z)', lambda m: '\n' * m.group().count('\n'), open(path, encoding='utf-8').read())
def tools():
    """検査と道具のファイル { パス: 本文 }（目で読んだ値の .json を除く）"""
    return {p: open(p, encoding='utf-8').read() for p in sorted(glob.glob('scripts/*')) if os.path.isfile(p) and not p.endswith('.json')}
def code_lines():
    """作業木の *.php・*.js・*.css の行数の合計"""
    return sum(sum(1 for _ in open(f, encoding='utf-8')) for f in tree() if f.endswith(('.php', '.js', '.css')))
def pin_message(key, actual):
    """件数の固定（.claude/pins.tsv）と合わなければ、その理由。合えば None"""
    r = subprocess.run(['scripts/pins', key, str(actual)], capture_output=True, text=True)
    return None if r.returncode == 0 else r.stdout.strip() or 'scripts/pins が動かない'
def tree():
    """作業木のファイル（一覧の作り方は scripts/tree-files）"""
    files = [f for f in subprocess.run(['bash', 'scripts/tree-files'], capture_output=True, text=True).stdout.split('\n') if f]
    if not files: raise SystemExit('NG   shared: scripts/tree-files が1つも答えない')
    return files
def copy_tree(to, files):
    for f in files: os.makedirs(os.path.join(to, os.path.dirname(f)), exist_ok=True); shutil.copy2(f, os.path.join(to, f))
def caught(run):
    """検査が誤りを捕まえたか。3 は、照合が全部合い件数の固定だけが違うとき（誤りを捕まえたことにしない）"""
    return run.returncode not in (0, 3)
def attempt(name, cwd, limit=None):
    """検査 name（'ref-check --quick' のように引数も書ける）を cwd の写しで走らせる: (誤りを捕まえたか, 出力)。limit 秒で終わらなければ打ち切り、捕まえたと数える（誤りで終わらなくなった計算）"""
    p = subprocess.Popen(['bash', *('scripts/' + name).split()], cwd=cwd, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True, start_new_session=True)
    try: out, err = p.communicate(timeout=limit)
    except subprocess.TimeoutExpired:
        os.killpg(p.pid, signal.SIGKILL); p.communicate()   # 検査が起こした PHP・node も、まとめて止める（残ると、あとの誤りが遅くなり、偽の時間切れになる）
        return True, f'時間切れ（{limit:.0f} 秒）'
    return caught(p), out + err
def clean_run(name, checks, files):
    """誤りを当てる前の写しで検査が全部通ることを確かめ、1つの検査を待つ秒数を返す（かかった時間の 10 倍、600 秒以上）。元から落ちていると、どの誤りも「検出」に数えてしまうので、落ちたら不合格で終わる"""
    tmp = tempfile.mkdtemp(prefix='clean-'); began = time.monotonic()
    try:
        copy_tree(tmp, files)
        for c in checks:
            failed, said = attempt(c, tmp)
            if failed: print(f'NG   {name}: 誤りを入れる前から検査が落ちている（{c}: {next((l for l in said.splitlines() if l.startswith("NG")), "")[:200]}）。直してから当てる'); sys.exit(1)
    finally: shutil.rmtree(tmp, ignore_errors=True)
    return max(600, 10 * (time.monotonic() - began))
def shard(name, text, items):
    """--shard i/n: 並びの順に n 組へ順番に振り分けた i 組目。範囲の外・空の組は不合格（「0 個をすべて検出」で通さない）"""
    m = re.fullmatch(r'(\d+)/(\d+)', text or ''); k, n = (int(m[1]), int(m[2])) if m else (0, 0)
    if not 1 <= k <= n: print(f'NG   {name}: --shard は i/n（1 ≤ i ≤ n）で指定する'); sys.exit(1)
    mine = [x for i, x in enumerate(items) if i % n == k - 1]
    if not mine: print(f'NG   {name}: 組 {k}/{n} に誤りが1つも無い（組の数が誤りの数より多い）'); sys.exit(1)
    return mine, f'（組 {k}/{n}）'
LIMIT = 20   # 規則表の見分け方（正規表現）1つにかけてよい秒数（ふだんは、どれも 1 秒あまりで終わる）
def limit(check=None, table=None, name=None, said=()):
    """見分け方が終わらない（繰り返しの中の選択肢が、同じ文字を2通りに読める）とき、黙って走り続けない: 呼んでから LIMIT 秒たつと、検査 check の表 table の行 name を名指しして止まる。
    行ごとに呼び直し、表を読み終えたら引数なしで呼んで解く。said: それまでに見つけた NG の一覧（先に出す）"""
    def slow(*_):
        print('\n'.join([*said[:40], f'NG   {check}: {table}: [{name}] の見分け方が、{LIMIT} 秒たっても終わらない。直し方: 繰り返しの中の選択肢どうしが、同じ文字を2通りに読めないようにする（(a|a*)* の形を無くす。かっこの中身は、かっこを含まない形で書く）'])); sys.exit(1)
    signal.signal(signal.SIGALRM, slow); signal.alarm(LIMIT if check else 0)
def scope_table():
    """.claude/doc-free.tsv: (文書と規則のファイルの形の一覧, [検査, 読んでよい文書, skip か run])"""
    rows = [l.rstrip('\n').split('\t') for l in open('.claude/doc-free.tsv', encoding='utf-8') if l.strip() and not l.startswith('#')]
    return next((r[1].split() for r in rows if r[0] == 'docs'), []), [r for r in rows if r[0] != 'docs']
def runs(check):
    """検査が動かすファイル: scripts/<検査> から、注釈の外で名指しているものをたどった先の全部"""
    seen, todo = [], ['scripts/' + check]
    while todo:
        p = todo.pop()
        if p in seen or not os.path.isfile(p): continue
        seen.append(p); s = '\n'.join(l for l in open(p, encoding='utf-8').read().split('\n') if not is_comment(l))
        todo += re.findall(r'(?<![\w.])(?:scripts/[\w.-]+|debug_test\.php)', s) + ['scripts/shared.py'] * bool(re.search(r'\bimport shared|from shared import', s)) if p.startswith('scripts/') else []
    return seen
if __name__ == '__main__' and sys.argv[1:2] == ['dictionaries']: print(' '.join(sorted(dictionaries())))
if __name__ == '__main__' and sys.argv[1:2] == ['product']: print(' '.join(product()))
if __name__ == '__main__' and sys.argv[1:2] == ['lines']: print(code_lines())
if __name__ == '__main__' and sys.argv[1:2] == ['code']: print('\n'.join(bare(p) for p in sys.argv[2:]))
