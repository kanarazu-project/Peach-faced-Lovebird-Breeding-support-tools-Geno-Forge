#!/usr/bin/env bash
# SessionStart: Skill の登録と発動条件を作業の前に照合し、不一致を文脈の先頭へ入れる。
# 標準出力は文脈に追加される。不一致が無ければ何も出さない。
cat >/dev/null
root="${CLAUDE_PROJECT_DIR:-$(cd "$(dirname "$0")/../.." && pwd)}"
# 自己修復: このクローンで pre-commit が有効でなければ有効にする（コンテナが入れ替わると core.hooksPath が消え、
# 検査を通らないコミットができていた。2026-12-16）
# 直すのは「何も設定されていない」ときだけ。利用者が別のフックの置き場所（.husky・全体の設定など）を選んでいたら、
# 上書きせずに知らせる（黙って上書きすると、利用者のフックが止まる。2026-12-19 のレビューで再現）
if [ -d "$root/.githooks" ]; then
  hp="$(git -C "$root" config --get core.hooksPath 2>/dev/null)"
  if [ -z "$hp" ]; then
    git -C "$root" config core.hooksPath .githooks && echo "【自己修復】pre-commit が無効だったので有効にした（git config core.hooksPath .githooks）。"
  elif [ "$hp" != ".githooks" ]; then
    echo "【注意】core.hooksPath が「$hp」になっていて、このリポジトリの pre-commit（.githooks）が動かない。上書きはしていない。使うなら: git config core.hooksPath .githooks"
  fi
fi
[ -f "$root/scripts/route-check" ] || exit 0
if ! out="$(bash "$root/scripts/route-check" 2>&1)"; then
  echo "【最優先】Skill の登録か発動条件に不一致がある。依頼された作業に入る前に、次の不一致と修正案を報告し、直せ（CLAUDE.md「このファイルの保ち方」）。"
  printf '%s\n' "$out" | grep '^NG'
fi
exit 0
