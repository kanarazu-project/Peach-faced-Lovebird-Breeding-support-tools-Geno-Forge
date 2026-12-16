#!/usr/bin/env bash
# PostToolUse（Edit・Write）: 編集したファイルだけに、規則表（rule-lint）と SSOT リテラル検査（ssot-literal-check）をその場で当てる。
# 違反があれば終了コード 2 で知らせ、次へ進む前に直させる（コミット時の pre-commit・CI の agent-check より手前の関門）。
# リポジトリの外のファイル・検査の対象にならないファイルは何もしない。
root="${CLAUDE_PROJECT_DIR:-$(cd "$(dirname "$0")/../.." && pwd)}"
input="$(cat)"
file="$(printf '%s' "$input" | python3 -I -c 'import sys, json
try:
    d = json.load(sys.stdin)
except Exception:
    sys.exit(0)
print((d.get("tool_input") or {}).get("file_path") or "")')"
[ -n "$file" ] && [ -f "$file" ] || exit 0
case "$file" in "$root"/*) rel="${file#"$root"/}" ;; *) exit 0 ;; esac
cd "$root" || exit 0
out=""
o="$(bash scripts/rule-lint "$rel" 2>&1)" || out+="$o"$'\n'
o="$(bash scripts/ssot-literal-check "$rel" 2>&1)" || out+="$o"$'\n'
[ -z "$out" ] && exit 0
{
  echo "編集した ${rel} が規則に反している。次へ進む前に直せ（規則: .claude/rule-lint.tsv・docs/ssot.md）。"
  printf '%s' "$out" | grep '^NG'
} >&2
exit 2
