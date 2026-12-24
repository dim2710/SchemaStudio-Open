<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once __DIR__.'/resourcehelper.class.php';

/** Shared selection for resource-backed lists. No property resolution or graph mutation. */
final class SchemaStudioResourceListSource {
    public static function select($helper, $origin, array $list, $includeExclusions = false) {
        $source=$list['source']??null;
        $ids=[];$parents=[];$truncated=false;
        if ($source==='children') $parents=[(int)$origin->get('id')];
        elseif ($source==='tv') $ids=$helper->parseIds($helper->tvValue($origin,$list['value']),$truncated);
        elseif ($source==='ids') $ids=$helper->parseIds($list['value'],$truncated);
        elseif ($source==='parents') $parents=$helper->parseIds($list['value'],$truncated);
        else throw new InvalidArgumentException('SS028_INVALID_RESOURCE_LIST_SOURCE');
        $context=$origin->get('context_key');
        $candidates=$helper->candidateResources($ids,$parents,$context,$truncated);
        $items=[];$seen=[];$excluded=0;$exclusions=[];
        foreach ($candidates as $candidate) {
            list($id,$item)=$candidate;
            $reason=null;
            // Keep the existing public eligibility checks and the legacy diagnostic priority.
            if (isset($seen[$id])) $reason='duplicate';
            elseif (!$item) $reason='missing';
            elseif ((int)$item->get('deleted')) $reason='deleted';
            elseif (!(int)$item->get('published')) $reason='unpublished';
            elseif (!$helper->isPublic($item)) $reason='denied';
            elseif ($id===(int)$origin->get('id')) $reason='self';
            elseif ($item->get('context_key')!==$context) $reason='context';
            elseif (count($items)>=SchemaStudioResourceHelper::MAX_CANDIDATES) $reason='limit';
            $seen[$id]=true;
            if ($reason!==null) {
                ++$excluded;
                // Internal opt-in for the existing authorized preview only; not public data.
                if ($includeExclusions && $excluded<=SchemaStudioResourceHelper::MAX_CANDIDATES) {
                    $exclusions[]=['id'=>$id,'reason'=>$reason];
                }
                continue;
            }
            $items[]=$item;
        }
        return ['items'=>$items,'found'=>count($candidates),'accepted'=>count($items),
            'excluded'=>$excluded,'truncated'=>$truncated,'exclusions'=>$exclusions];
    }
}
