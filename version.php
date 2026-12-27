<?php
/**
 * アプリの名前と版（正本）。画面の題名・血統書・アプリ内 README は、ここから引く。README.md の題名との一致は scripts/doc-check が確かめる。
 * 保存先の名前（birds.js・app.js・family.js の genoforge_…）は、公開後に変えると、保存済みの記録が読めなくなる。公開先の URL（/gene-forge/）はサーバーの場所
 * 登録データの版（birds.js の BirdDB.VERSION）は別: 記録の形を変えたときだけ上げる（上げると、保存済みの記録の移行が走る）
 */
const APP_NAME = 'Geno-Forge';
const APP_VERSION = '8.0';
