<?php
$lines = file('C:/ProgramData/envkit/projects/web-access-multi-vulcanizing-shop/resources/views/pages/shop_owner/⚡service-post-table/service-post-table.blade.php');
for ($i = 234; $i < 245; $i++) {
    echo ($i+1) . ": " . $lines[$i];
}
?>