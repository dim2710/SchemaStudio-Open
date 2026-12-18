var SchemaStudio = SchemaStudio || {};
SchemaStudio.config = SchemaStudio.config || {};
SchemaStudio.action = function(action) {
    return 'mgr/resourceconfig/' + action;
};
SchemaStudio.decode = function(value, fallback) {
    try { return Ext.decode(value); } catch (e) { return fallback || {}; }
};
