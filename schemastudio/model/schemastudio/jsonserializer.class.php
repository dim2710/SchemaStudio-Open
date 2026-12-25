<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}

/** Shared, bounded JSON-LD serialization. Only process json_encode output. */
final class SchemaStudioJsonSerializer {
    const MAX_JSON_BYTES=2097152;

    public static function encode(array $graph) {
        $json=json_encode(['@context'=>'https://schema.org','@graph'=>$graph],
            JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE);
        if ($json===false || strlen($json)>self::MAX_JSON_BYTES) return null;
        $length=strlen($json);$bytes=$length;$offset=0;$copied=0;$out='';
        // Scan only literal brackets within quoted strings, including object keys.
        // Escaped pairs cannot contain a literal bracket in valid json_encode output.
        while (($quote=strpos($json,'"',$offset))!==false) {
            $offset=$quote+1;
            while ($offset<$length) {
                $span=strcspn($json,'"\\',$offset);
                if ($span>0) {
                    $count=substr_count($json,'[',$offset,$span)+substr_count($json,']',$offset,$span);
                    if ($count) {
                        $bytes+=5*$count;
                        if ($bytes>self::MAX_JSON_BYTES) return null;
                        $out.=substr($json,$copied,$offset-$copied);
                        $out.=str_replace(['[',']'],['\u005B','\u005D'],substr($json,$offset,$span));
                        $copied=$offset+$span;
                    }
                }
                $offset+=$span;
                if ($offset >= $length) return null;
                if ($json[$offset]==='"') {++$offset;break;}
                $offset+=2;
            }
        }
        if ($copied===0) return $json;
        return $out.substr($json,$copied);
    }
}
