// Synthetic AJAX protocol double; not real MODX or native SQL.
(function(){
 var old=MODx.Ajax.request, seq=0, tokens=Object.create(null);
 window.revisionCalls=[];
 function token(scope,key){var k=scope+':'+key;if(!tokens[k])tokens[k]=(++seq).toString(16).padStart(64,'0');return tokens[k];}
 window.revisionExternalChange=function(scope,key){delete tokens[scope+':'+key];return token(scope,key);};
 function exists(scope,key){if(scope==='template')return typeof stored!=='undefined'&&Object.prototype.hasOwnProperty.call(stored,key);if(scope==='resource')return typeof overrides!=='undefined'&&Object.prototype.hasOwnProperty.call(overrides,key);return typeof profiles!=='undefined'&&Object.prototype.hasOwnProperty.call(profiles,key);}
 MODx.Ajax.request=function(req){
  var p=req.params,op=p.op,scope=p.scope,key,translated=op;
  if(op==='load'&&p.revision_api===1)scope='template';else if(op==='global_load'&&p.revision_api===1)scope='global';else if(!/^versioned_/.test(op))return old.call(this,req);
  key=scope==='global'?p.context_key:Number(scope==='resource'?p.resource_id:p.template_id);
  revisionCalls.push(Object.assign({},p));
  var mutation=op==='versioned_save'||op==='versioned_reset';
  if(mutation&&p.revision!==token(scope,key)){setTimeout(function(){req.listeners.failure.fn({message:'SS028: конфликт редакции'});},5);return;}
  if(op==='versioned_read')translated='resource';
  if(op==='versioned_save')translated=scope==='global'?'global_save':'save';
  if(op==='versioned_reset')translated='reset';
  if(op==='versioned_import')translated=scope==='global'?'global_import':'import';
  if(op==='versioned_export')translated=scope==='global'?'global_export':'export';
  var forwarded=Object.assign({},req,{params:Object.assign({},p,{op:translated}),listeners:Object.assign({},req.listeners)});
  forwarded.listeners.success={fn:function(r){var o=r.object||{};o.scope=scope;o.key=key;
   if(op!=='versioned_import'&&op!=='versioned_export'){
    if(mutation)revisionExternalChange(scope,key);
    o.revision=token(scope,key);o.exists=exists(scope,key);o.legacy=!!o.legacy;
    if(op==='versioned_reset')o.config=null;
   }
   r.object=o;req.listeners.success.fn(r);
  }};
  old.call(this,forwarded);
 };
})();
