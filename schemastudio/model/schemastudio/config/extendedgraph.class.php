<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once __DIR__.'/configenvelope.class.php';
require_once dirname(__DIR__).'/jsonserializer.class.php';
require_once __DIR__.'/globalenvelope.class.php';
require_once __DIR__.'/templategraph.class.php';
require_once __DIR__.'/itemlistgraph.class.php';
require_once dirname(__DIR__).'/helpers/servicepricesource.class.php';

/** Internal candidate composition only. Never call from the public renderer until
 * visibility, storage, cache and native MODX integration gates are satisfied. */
final class SchemaStudioExtendedGraph {
    const MAX_JSON_BYTES=SchemaStudioJsonSerializer::MAX_JSON_BYTES;
    const MAX_ISSUES=500;

    private static function addIssues(array &$out,$stage,array $issues) {
        foreach($issues as $issue) {
            ++$out['issueCount'];
            if(count($out['issues'])<self::MAX_ISSUES) $out['issues'][]=['stage'=>$stage]+$issue;
        }
    }
    private static function finish(array $out) {
        $out['issuesTruncated']=$out['issueCount']>count($out['issues']);
        return $out;
    }
    private static function jsonFits(array $graph) {
        return SchemaStudioJsonSerializer::encode($graph)!==null;
    }

    private static function find(array $graph,$id,array $types) {
        $matches=[];
        foreach($graph as $i=>$node) {
            if(($node['@id']??null)===$id) $matches[]=$i;
        }
        if(count($matches)!==1 || !in_array($graph[$matches[0]]['@type']??null,$types,true)) return null;
        return $matches[0];
    }
    private static function target($selector,$url,$base,array $graph) {
        $page=[
            'WebPage'=>['webpage',SchemaStudioSingletonGraph::pageTypes()],
            'ServicePage'=>['service',['Service']],
            'SoftwareApplication'=>['softwareapplication',['SoftwareApplication']],
            'Product'=>['product',['Product']],
            'CreativeWork'=>['creativework',['CreativeWork']],
            'RelatedServices'=>['related-services',['ItemList']],
            'CompanyServices'=>['company-services',['OfferCatalog']],
            'FAQPage'=>['faq',['FAQPage']],
        ];
        if(isset($page[$selector])) {
            list($fragment,$types)=$page[$selector];
            $id=$url.'#'.$fragment;
            return self::find($graph,$id,$types)!==null?$id:null;
        }
        if(strpos($selector,'instance:')===0) {
            $id=$url.'#list-'.substr($selector,9);
            return self::find($graph,$id,['ItemList'])!==null?$id:null;
        }
        if($base===null) return null;
        $fragments=['Person'=>['person'],'Organization'=>['organization'],
            'LocalBusiness'=>['localbusiness','organization'],'WebSite'=>['website']];
        $ids=[];
        foreach($fragments[$selector]??[] as $fragment) {
            $id=$base.'#'.$fragment;
            if(self::find($graph,$id,[$selector])!==null) $ids[]=$id;
        }
        return count($ids)===1?$ids[0]:null;
    }
    private static function countDefinitions($value,$id,$depth=0) {
        if(!is_array($value)) return 0;
        if($depth>32) throw new InvalidArgumentException('SS028_GRAPH_DEPTH');
        $count=(isset($value['@type']) && ($value['@id']??null)===$id)?1:0;
        foreach($value as $v) if(is_array($v)) $count+=self::countDefinitions($v,$id,$depth+1);
        return $count;
    }

    /** $profile: trusted context-specific {context,config,settings}; never supplied by a
     * request parameter. Evidence and Gallery reader are likewise trusted internal inputs. */
    public static function buildCandidate(SchemaStudioModxBase $modx,SchemaStudioResourceHelper $helper,$origin,
        array $config,DateTimeImmutable $now,DateTimeZone $zone,$profile=null,
        array $reviewEvidence=[],?SchemaStudioGalleryReader $gallery=null,bool $configuredSources=false,bool $managerPreview=false) {
        $config=SchemaStudioConfigEnvelope::validate($config);
        $out=['graph'=>[],'diagnostics'=>[],'issues'=>[],'issueCount'=>0,'issuesTruncated'=>false,
            'listStats'=>[],'nextTransition'=>null,'previewOnly'=>true,'jsonBudgetOk'=>true];
        if(!$origin || !$helper->isPublic($origin)) {
            self::addIssues($out,'General',[['reason'=>'excluded_origin']]);
            return self::finish($out);
        }
        if(!$config['enabled']) return self::finish($out);
        $url=$helper->makeUrl($origin->get('id'));
        if(SchemaStudioGlobalGraph::url($url)===null || parse_url($url,PHP_URL_FRAGMENT)!==null) {
            self::addIssues($out,'General',[['reason'=>'invalid_identity']]);return self::finish($out);
        }
        $extension=$config['extension']??SchemaStudioExtensionConfig::emptyConfig();
        $legacy=SchemaStudioConfigEnvelope::legacyPart($config);
        // Keep old Offer drafts intact in storage but do not read them in the candidate.
        if($extension['servicePricing']!==null && isset($legacy['blocks']['ServicePage']['properties'])) {
            foreach($legacy['blocks']['ServicePage']['properties'] as $name=>&$p)
                if(strpos($name,'offers.')===0) $p['enabled']=false;
            unset($p);
        }
        $diag=new SchemaStudioDiagnostics();
        $built=(new SchemaStudioTemplateGraph($modx,$helper,$diag,false,true))->build($origin,$legacy);
        $graph=$built['graph'];
        if($extension['servicePricing']!==null) {
            $id=$url.'#service';$i=self::find($graph,$id,['Service']);
            if($i===null || self::countDefinitions($graph,$id)!==1) {
                self::addIssues($out,'Service',[['reason'=>'service_target_unavailable_or_ambiguous']]);
            } else {
                $p=SchemaStudioServicePriceSource::build($helper,$origin,$extension['servicePricing'],$now,$zone);
                unset($graph[$i]['offers']);
                if($p['offers']) $graph[$i]['offers']=$extension['servicePricing']['mode']==='ordinary'?$p['offers'][0]:$p['offers'];
                $out['nextTransition']=$p['nextTransition'];self::addIssues($out,'Service',$p['issues']);
            }
        }
        $single=SchemaStudioSingletonGraph::build($helper,$origin,$graph,$extension['singletons']);
        $graph=$single['graph'];self::addIssues($out,'Singletons',$single['issues']);
        $lists=SchemaStudioItemListGraph::build($helper,$origin,$config['instances']??[],$graph,$gallery,$configuredSources?$modx:null,$managerPreview);
        $graph=array_merge($graph,$lists['graph']);$out['listStats']=$lists['stats'];
        self::addIssues($out,'ItemList',$lists['issues']);
        $out['issueCount']+=max(0,$lists['issueCount']-count($lists['issues']));
        $base=null;
        if($profile!==null) {
            if(!is_array($profile) || ($profile['context']??null)!==$origin->get('context_key') ||
                !is_array($profile['config']??null) || !is_array($profile['settings']??null)) {
                self::addIssues($out,'Global',[['reason'=>'context_mismatch']]);
            } else {
                $global=SchemaStudioGlobalEnvelope::validate($profile['config']);
                if($graph && $global['enabled']) {
                    $base=SchemaStudioGlobalGraph::base($global['base']!==''?$global['base']:($profile['settings']['site_url']??''));
                    if($base===null) self::addIssues($out,'Global',[['reason'=>'invalid_global_base']]);
                    else {
                        $graph=(new SchemaStudioGlobalGraph($diag))->enrich($graph,SchemaStudioGlobalEnvelope::legacyPart($global),$profile['settings']);
                        if(isset($global['person'])) {
                            $person=SchemaStudioSingletonGraph::build($helper,$origin,$graph,[],null,
                                ['context'=>$profile['context'],'base'=>$base,'block'=>$global['person']]);
                            $graph=$person['graph'];self::addIssues($out,'Global',$person['issues']);
                        }
                    }
                }
            }
        }
        // Resolve portable selectors only after all definitions are present.
        $page=$extension['page'];
        if($page!==null && $page['mainEntity']!==null && $page['mainEntity']!=='none') {
            $target=self::target($page['mainEntity'],$url,$base,$graph);
            if($target===null) self::addIssues($out,'WebPage',[['reason'=>'main_entity_unavailable']]);
            $page['mainEntity']=$target??'none';
        }
        $relations=[];
        foreach($extension['relations'] as $r) {
            $from=self::target($r['from'],$url,$base,$graph);$to=self::target($r['to'],$url,$base,$graph);
            if($from===null || $to===null) self::addIssues($out,'Relations',[['reason'=>'relation_target_unavailable']]);
            else $relations[]=['from'=>$from,'property'=>$r['property'],'to'=>$to];
        }
        $linked=SchemaStudioSingletonGraph::build($helper,$origin,$graph,[],$page,null,$relations);
        $graph=$linked['graph'];self::addIssues($out,'Relations',$linked['issues']);
        foreach($extension['reviews'] as $r) {
            if(!$r['config']['enabled']) continue;
            $subject=self::target($r['subject'],$url,$base,$graph);
            if($subject===null) {self::addIssues($out,'Review',[['reason'=>'review_subject_unavailable']]);continue;}
            if(self::countDefinitions($graph,$subject)!==1) {
                self::addIssues($out,'Review',[['reason'=>'review_subject_ambiguous']]);continue;
            }
            $review=SchemaStudioReviewSource::build($helper,$origin,$graph,$subject,$r['config'],$reviewEvidence[$r['subject']]??null,$configuredSources);
            $graph=$review['graph'];
            $reviewIssues=[];foreach($review['issues'] as $issue) $reviewIssues[]=isset($issue['diagnostic_member'])?(['review_subject'=>$r['subject']]+$issue):$issue;
            self::addIssues($out,'Review',$reviewIssues);
        }
        $out['diagnostics']=$diag->toArray();
        if(!self::jsonFits($graph)) {
            self::addIssues($out,'General',[['reason'=>'combined_graph_budget']]);
            $out['jsonBudgetOk']=false;$out['nextTransition']=null;
            // Legacy block counters and effects must agree with the withheld final candidate.
            foreach($out['diagnostics'] as &$finding) {
                if (!in_array($finding['block']??null,['RelatedServices','CompanyServices','FAQPage'],true)) continue;
                if (($finding['context']['status']??null)==='generated') {
                    $finding['level']='info';$finding['message']='Блок не включён в итоговый граф: превышен лимит.';
                    $finding['context']['status']='skipped';$finding['context']['count']=0;
                }
                if (in_array($finding['context']['effect']??null,['property_omitted','mapping_omitted'],true))
                    $finding['context']['effect']='item_omitted';
            }
            unset($finding);
            foreach($out['issues'] as &$issue) if (($issue['stage']??null)==='ItemList'&&in_array($issue['effect']??null,['property_omitted','property_partial','mapping_omitted'],true)) $issue['effect']='item_omitted';
            unset($issue);
            foreach($out['listStats'] as &$stats) {$stats['generated']=0;$stats['excluded']=$stats['found'];}unset($stats);
        } else $out['graph']=$graph;
        return self::finish($out);
    }
}
