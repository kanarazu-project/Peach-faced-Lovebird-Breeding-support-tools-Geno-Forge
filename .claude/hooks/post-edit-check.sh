#!/usr/bin/env bash
# PostToolUse: 編集したファイルだけに、規則表（rule-lint）と SSOT リテラル検査（ssot-literal-check）をその場で当てる。
# 違反があれば終了コード 2 で知らせ、次へ進む前に直させる（コミット時の pre-commit・CI の agent-check より手前の関門）。
# リポジトリの外のファイル・検査の対象にならないファイルは何もしない。
root="${CLAUDE_PROJECT_DIR:-$(cd "$(dirname "$0")/../.." && pwd)}"
input="$(cat)"
# python3 が無ければ検査できない。黙って通さず、理由を出して止める（規則表の検査も python3 で動く）
if ! command -v python3 >/dev/null 2>&1; then
  echo "python3 が見つからないので、編集したファイルに規則表と SSOT の検査を当てられない。python3 を入れてから続けよ。" >&2
  exit 2
fi
# 編集したファイルのリポジトリ内での相対パス。リポジトリの場所がシンボリックリンクでも、file_path が相対パス（入力の cwd か
# リポジトリから見た位置）でも、実体のパスで比べる（どちらかが食い違うと、検査せずに通していた。2026-12-19 のレビューで再現）
rel="$(printf '%s' "$input" | ROOT="$root" python3 -I -c 'import sys, json, os
try:
    d = json.load(sys.stdin)
except Exception:
    sys.exit(0)
f = (d.get("tool_input") or {}).get("file_path") or ""
if not f: sys.exit(0)
if not os.path.isabs(f): f = os.path.join(d.get("cwd") or os.environ["ROOT"], f)
root, f = os.path.realpath(os.environ["ROOT"]), os.path.realpath(f)
if os.path.isfile(f) and f.startswith(root + os.sep): print(os.path.relpath(f, root))')"
[ -n "$rel" ] || exit 0
cd -P "$root" || exit 0   # 実体のディレクトリへ（シンボリックリンクのままだと検査が対象のファイルを見つけない）
out=""
o="$(bash scripts/rule-lint "$rel" 2>&1)" || out+="$o"$'\n'
o="$(bash scripts/ssot-literal-check "$rel" 2>&1)" || out+="$o"$'\n'
[ -z "$out" ] && exit 0
{
  echo "編集した ${rel} が規則に反している。次へ進む前に直せ（規則: .claude/rule-lint.tsv・docs/ssot.md）。"
  printf '%s' "$out" | grep '^NG' || printf '%s' "$out" | tail -n 5   # NG を書かずに落ちたら、出力の終わり
} >&2
exit 2
