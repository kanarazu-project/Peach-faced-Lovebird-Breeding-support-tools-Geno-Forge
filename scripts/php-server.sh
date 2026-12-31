# 検査が使う PHP のサーバーの起動（browser-test・ui-fuzz が読み込む）。起動の書き方は、ここだけに置く。
# serve <名前> <公開の場所> <記録のファイル> [php の引数…]: 空いているポートで起動し、返事をするまで待つ。<名前>_port と <名前>_pid に入れる。
# メモリ上限は PHP の標準（128MB）に固定する。上限の緩い環境でだけ通る重い処理を、ここで見つける（計算の時間の上限は version.php の CALC_SECONDS）
serve() {
  local name="$1" dir="$2" log="$3" port pid; shift 3
  port="$(node -e "const s=require('net').createServer();s.listen(0,'127.0.0.1',()=>{console.log(s.address().port);s.close();})")"
  # 開発用の Xdebug は本番のサーバーに無いので切る（入っている CI では計算が2倍以上遅くなり、頁の時間の上限に当たる）。Xdebug の呼び重ねの上限は、php-test が受け持つ
  XDEBUG_MODE=off php -d memory_limit=128M "$@" -S "127.0.0.1:$port" -t "$dir" >>"$log" 2>&1 & pid=$!
  printf -v "${name}_port" %s "$port"; printf -v "${name}_pid" %s "$pid"
  for _ in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$port/none" && return 0; sleep 0.1; done
}
