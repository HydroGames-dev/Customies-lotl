(function(root){
  'use strict';
  const error=m=>{throw Error(m);};
  const obj=v=>v!==null && typeof v==='object' && !Array.isArray(v);
  const own=(o,k)=>Object.prototype.hasOwnProperty.call(o,k);
  const php=s=>"'"+String(s).replaceAll('\\','\\\\').replaceAll("'","\\'")+"'";
  const value=v=>v===null?'null':typeof v==='boolean'?(v?'true':'false'):typeof v==='number'?String(v):typeof v==='string'?php(v):Array.isArray(v)?'['+v.map(value).join(', ')+']':'['+Object.entries(v).map(([k,x])=>php(k)+' => '+value(x)).join(', ')+']';
  function parse(text,maxKiB=128,maxValues=20000){
    if(typeof text!=='string'||text.length>maxKiB*1024)error(`Use at most ${maxKiB} KiB of JSON.`);
    let d;try{d=JSON.parse(text);}catch{error('Enter valid JSON, without comments or trailing commas.');}
    let count=0;function visit(v,depth){if(++count>maxValues||depth>32)error(`JSON is too complex (maximum depth 32 / ${maxValues.toLocaleString('en-US')} values).`);if(typeof v==='number'&&(!Number.isFinite(v)||(Number.isInteger(v)&&!Number.isSafeInteger(v))))error('JSON numbers must be finite and integer values must be safely representable.');if(v&&typeof v==='object')for(const x of Object.values(v))visit(x,depth+1);}visit(d,0);return d;
  }
  function number(v,path,min=-1e6,max=1e6,integer=false){if(typeof v!=='number'||!Number.isFinite(v)||v<min||v>max||(integer&&!Number.isSafeInteger(v)))error(`${path}: expected ${integer?'an integer':'a finite number'} from ${min} to ${max}.`);return v;}
  function text(v,path){if(typeof v!=='string'||v.length>1024)error(`${path}: expected a string of at most 1024 characters.`);return v;}
  function bool(v,path){if(typeof v!=='boolean')error(`${path}: expected true or false.`);return v;}
  function vector(v,path){if(!Array.isArray(v)||v.length!==3)error(`${path}: use three numbers.`);return v.map(x=>number(x,path));}
  const vec=v=>'new Vector3('+v.join(', ')+')';
  function identifier(id){if(typeof id!=='string'||!/^\w[\w.-]*:[a-z0-9_./-]+$/.test(id)||id!==id.toLowerCase()||id.startsWith('minecraft:'))error('Use your own lowercase namespace:name identifier.');return id;}
  function className(s){if(!/^[A-Za-z][A-Za-z0-9_]{0,47}$/.test(s)||/^(class|trait|interface|enum|match|fn|function|new|extends|implements|abstract|final|readonly|public|private|protected|static|self|parent|true|false|null|int|float|string|bool|array|object|mixed|never|void|iterable|resource|yield|echo|return|if|else|while|switch|case|try|catch|throw|use|namespace|const|unset|isset|empty|eval|exit|die|print|include|require|clone|list|global|var|callable|and|or|xor|break|continue|do|for|foreach|default|declare|instanceof|insteadof|as|finally|goto)$/i.test(s))error('Choose a PHP class name using 1–48 letters/digits/underscores, starting with a letter, without PHP keywords.');return s;}
  const aabb=b=>'new AxisAlignedBB('+b.join(', ')+')';
  function bounds(box,path='box'){
    if(!obj(box))error(path+': expected a box object.');
    let min,max;
    if(own(box,'min')||own(box,'max')){if(own(box,'origin')||own(box,'size'))error(path+': choose min/max or origin/size.');min=vector(box.min,path+'.min');max=vector(box.max,path+'.max');}
    else{const o=vector(box.origin??[-8,0,-8],path+'.origin'),s=vector(box.size??[16,16,16],path+'.size');if(s.some(v=>v<=0))error(path+': sizes must be positive.');min=[8-o[0]-s[0],o[1],o[2]+8];max=[8-o[0],o[1]+s[1],o[2]+s[2]+8];}
    if(min.some((x,i)=>x<0||max[i]>[16,24,16][i]||x>=max[i]))error(path+': bounds must increase inside X/Z 0–16 and Y 0–24.');
    return {min,max,local:[...min.map(x=>x/16),...max.map(x=>x/16)]};
  }
  // Format 1.26.70 named shapes; a custom voxel shape needs the VoxelShape experiment and is not converted.
  const SHAPES={'minecraft:unit_cube':true,'minecraft:empty':false};
  function boxes(v,path='collision',limit=32){
    if(typeof v==='string'){if(!own(SHAPES,v))error(path+': custom voxel shape '+v+' is experimental (VoxelShape); use boxes, minecraft:unit_cube or minecraft:empty.');v=SHAPES[v];}
    if(v===false)return []; if(v===true||v===undefined)return [bounds({})];
    const list=Array.isArray(v)?v:[v];if(list.length>limit)error(path+': at most '+limit+' boxes'+(limit<32?' on Bedrock 26.60 (format 1.26.70 and 1.26.70 hosts allow 32).':'.'));return list.map((b,i)=>bounds(b,path+'['+i+']'));
  }
  // True when a format_version string is at least the given release; missing or malformed versions count as older.
  function versionAtLeast(format,minimum){
    if(typeof format!=='string'||!/^\d+(\.\d+){1,3}$/.test(format))return false;
    const a=format.split('.').map(Number),b=minimum.split('.').map(Number);
    for(let i=0;i<Math.max(a.length,b.length);i++){const x=a[i]??0,y=b[i]??0;if(x!==y)return x>y;}
    return true;
  }
  function rotate(b,direction='north'){
    let [x,y,z,xx,yy,zz]=b;const turns=['north','west','south','east'].indexOf(direction);if(turns<0)error('Choose a cardinal direction.');
    for(let i=0;i<turns;i++)[x,z,xx,zz]=[z,1-xx,zz,1-x];return [x,y,z,xx,yy,zz];
  }
  function visualize(input,direction='north'){
    const d=typeof input==='string'?parse(input):input;if(!obj(d))error('Use an object with collision and selection fields.');
    const collision=boxes(d.collision??d['minecraft:collision_box']??true),selection=boxes(d.selection??d['minecraft:selection_box']??true);
    if(selection.length>1)error('A selection box is a single box or a boolean.');
    return {collision:collision.map(b=>rotate(b.local,direction)),selection:selection.map(b=>rotate(b.local,direction)),voxel:collision.map(({min,max})=>({min,max})),php:collision.map(b=>aabb(rotate(b.local,direction)))};
  }
  function stateDefinitions(input){
    if(!obj(input))error('description.states must be an object.');const result={};let product=1;
    for(const [name,list] of Object.entries(input)){
      if(!name.includes(':')||!Array.isArray(list)||!list.length||list.length>16)error(name+': states need a namespaced name and 1–16 explicit values.');
      text(name,'state name');for(const v of list)if(typeof v==='string')text(v,'state value');
      if(!list.every(v=>['string','boolean'].includes(typeof v)||(typeof v==='number'&&Number.isSafeInteger(v)))||!list.every(v=>typeof v===typeof list[0])||new Set(list).size!==list.length)error(name+': use unique values of one bool/int/string type.');
      product*=list.length;if(product>65536)error('State product exceeds the authoring tool limit of 65,536.');result[name]=list;
    }return result;
  }
  // Parse a deliberately small Molang subset; never execute user input as JavaScript or PHP.
  function condition(source,states){
    if(typeof source!=='string'||source.length>4096)return null;
    const tokens=[];let pos=0;
    while(pos<source.length){
      const rest=source.slice(pos),space=/^\s+/.exec(rest);if(space){pos+=space[0].length;continue;}
      const q=/^(?:q|query)\.block_state\(\s*'([a-z0-9_:./-]+)'\s*\)/i.exec(rest);
      if(q){if(!own(states,q[1]))return null;tokens.push({type:'atom',php:'$this->getState('+php(q[1])+')?->getCurrentValue()'});pos+=q[0].length;continue;}
      const s=/^'([^'\\]*)'/.exec(rest),n=/^-?(?:\d+(?:\.\d+)?|\.\d+)/.exec(rest),b=/^(true|false)\b/.exec(rest),op=/^(==|!=|<=|>=|&&|\|\||[!()<>])/.exec(rest);
      if(s){tokens.push({type:'atom',php:php(s[1])});pos+=s[0].length;}
      else if(n){if(!Number.isFinite(Number(n[0])))return null;tokens.push({type:'atom',php:String(Number(n[0]))});pos+=n[0].length;}
      else if(b){tokens.push({type:'atom',php:b[1]});pos+=b[0].length;}
      else if(op){tokens.push({type:op[0],php:op[0]});pos+=op[0].length;}
      else return null;
    }
    let i=0;function primary(){if(tokens[i]?.type==='!'){i++;return '(!'+primary()+')';}if(tokens[i]?.type==='('){i++;const x=or();if(tokens[i++]?.type!==')')throw Error();return '('+x+')';}if(tokens[i]?.type!=='atom')throw Error();return tokens[i++].php;}
    function compare(){let x=primary();if(['==','!=','<','>','<=','>='].includes(tokens[i]?.type)){const op=tokens[i++].php;x='('+x+' '+op+' '+primary()+')';}return x;}
    function and(){let x=compare();while(tokens[i]?.type==='&&'){i++;x='('+x+' && '+compare()+')';}return x;}
    function or(){let x=and();while(tokens[i]?.type==='||'){i++;x='('+x+' || '+and()+')';}return x;}
    try{const result=or();return i===tokens.length?result:null;}catch{return null;}
  }
  function adapter(kind,name,v,notes,path,format){
    const modern=versionAtLeast(format,'1.26.70');
    const n=(x,lo=-1e6,hi=1e6,int=false)=>number(x,path,lo,hi,int),t=x=>text(x,path),p=x=>php(t(x));
    function fields(keys){if(!obj(v))error(path+': expected an object.');for(const key of Object.keys(v))if(!keys.includes(key))notes.push(path+'.'+key+': not converted; review manually.');return v;}
    const simple=kind==='block'?{
      'minecraft:friction':['FrictionComponent',0,.9,false], 'minecraft:light_emission':['LightEmissionComponent',0,15,true], 'minecraft:light_dampening':['LightDampeningComponent',0,15,true]
    }:{'minecraft:max_stack_size':['MaxStackSizeComponent',1,64,true],'minecraft:damage':['DamageComponent',0,32767,true],'minecraft:fuel':['FuelComponent',.05,1e6,false],'minecraft:swing_duration':['SwingDurationComponent',0,1000,false],'minecraft:storage_weight_limit':['StorageWeightLimitComponent',0,64,true]};
    if(own(simple,name)){const [cls,lo,hi,int]=simple[name];if(obj(v))fields(['value','duration']);return 'new '+(kind==='block'?'B':'I')+'\\'+cls+'('+n(obj(v)?v.value??v.duration:v,lo,hi,int)+')';}
    if(name==='minecraft:display_name'){if(obj(v))fields(['value']);return 'new '+(kind==='block'?'B':'I')+'\\DisplayNameComponent('+p(obj(v)?v.value:v)+')';}
    if(kind==='block'){
      switch(name){
        case 'minecraft:collision_box':{
          if(typeof v==='string'){if(!modern)error(path+': named shapes need format_version 1.26.70 or later.');if(own(SHAPES,v))notes.push(path+': '+v+' needs the VoxelShape experiment in a pack; converted to the equivalent '+(SHAPES[v]?'full box':'disabled collision')+', which needs none.');}
          const list=boxes(v,path,modern?32:16);
          if(list.length>16)notes.push(path+': '+list.length+' boxes need a Bedrock 1.26.70 or later host; 26.60 hosts reject more than 16.');
          const fieldsUsed=(Array.isArray(v)?v:obj(v)?[v]:[]).filter(obj);
          if(modern&&fieldsUsed.some(b=>own(b,'origin')||own(b,'size')))notes.push(path+': format 1.26.70 collision boxes use min/max; origin/size is converted the same way, but update the file.');
          if(!modern&&fieldsUsed.some(b=>own(b,'min')||own(b,'max')))notes.push(path+': min/max collision boxes are the format 1.26.70 field names; the converter accepts them, but a 26.60 pack should use origin/size.');
          return list.length?'(new B\\CollisionBoxComponent())->addBoxes(['+list.map(b=>'Box::fromMinMax('+vec(b.min)+', '+vec(b.max)+')').join(', ')+'])':'new B\\CollisionBoxComponent(false)';}
        case 'minecraft:selection_box':{const list=boxes(v,path);if(list.length>1)error(path+': use a single selection box.');if(!list.length)return 'new B\\SelectionBoxComponent(false)';const {min,max}=list[0];return 'new B\\SelectionBoxComponent(true, '+vec([8-max[0],min[1],min[2]-8])+', '+vec(max.map((x,i)=>x-min[i]))+')';}
        case 'minecraft:geometry':{if(typeof v==='string')return 'new B\\GeometryComponent('+p(v)+')';fields(['identifier','bone_visibility','culling','culling_layer','culling_shape','uv_lock']);return 'new B\\GeometryComponent('+p(v.identifier)+', '+value(v.bone_visibility??{})+', '+p(v.culling??'')+', '+p(v.culling_layer??'minecraft:culling_layer.undefined')+', '+p(v.culling_shape??'minecraft:empty')+', '+value(v.uv_lock??false)+')';}
        case 'minecraft:material_instances':{
          if(!obj(v))error(path+': expected a material map.');const material=[];
          for(const [face,m] of Object.entries(v)){if(!obj(m))error(path+'.'+face+': expected a material object.');for(const k of Object.keys(m))if(!['texture','render_method','tint_method','ambient_occlusion','face_dimming','isotropic'].includes(k))notes.push(path+'.'+face+'.'+k+': not converted.');
            const render=m.render_method??'opaque',tint=m.tint_method??'none';if(!['opaque','blend','alpha_test','double_sided','alpha_test_single_sided','alpha_test_to_opaque','alpha_test_single_sided_to_opaque','blend_to_opaque'].includes(render))error(path+': unsupported render_method '+render);
            if(!['none','default_foliage','birch_foliage','evergreen_foliage','dry_foliage','grass','water'].includes(tint))error(path+': unsupported tint_method '+tint);
            material.push('new Material('+php(face)+', '+p(m.texture)+', RenderMethod::from('+php(render)+'), TintMethod::from('+php(tint)+'), '+n(m.ambient_occlusion??1,0,1)+', '+value(m.face_dimming??true)+', '+value(m.isotropic??false)+')');
          }return 'new B\\MaterialInstancesComponent(['+material.join(', ')+'])';
        }
        case 'minecraft:transformation':{fields(['rotation','rotation_pivot','scale','scale_pivot','translation']);const r=vector(v.rotation??[0,0,0],path);if(r.some(x=>x%90!==0))error(path+': this wrapper requires quarter-turn rotations.');return 'new B\\TransformationComponent('+[r,vector(v.rotation_pivot??[0,0,0],path),vector(v.scale??[1,1,1],path),vector(v.scale_pivot??[0,0,0],path),vector(v.translation??[0,0,0],path)].map(vec).join(', ')+')';}
        case 'minecraft:destructible_by_mining':if(typeof v==='boolean'){if(!v){notes.push(path+': unbreakable client metadata is not representable by this wrapper; add server policy manually.');return null;}return 'new B\\DestructibleByMiningComponent()';}fields(['seconds_to_destroy','base_time_to_destroy']);
          // Format 1.26.70 renames seconds_to_destroy to base_time_to_destroy. Vanilla 1.26.70 data sends the
          // value unchanged (calcite_stairs 0.75, chiseled_soulshale 2), so it is passed through as-is.
          if(v.base_time_to_destroy!==undefined){if(v.seconds_to_destroy!==undefined)error(path+': use either seconds_to_destroy or base_time_to_destroy, not both.');const time=n(v.base_time_to_destroy,0);notes.push(path+': base_time_to_destroy ('+time+', format 1.26.70) is sent unchanged, like seconds_to_destroy; set matching PHP hardness.');return 'new B\\DestructibleByMiningComponent('+time+')';}
          return 'new B\\DestructibleByMiningComponent('+n(v.seconds_to_destroy??0,0)+')';
        case 'minecraft:destructible_by_explosion':if(typeof v==='boolean'){if(!v){notes.push(path+': explosion immunity needs custom server handling.');return null;}return 'new B\\DestructibleByExplosionComponent()';}fields(['explosion_resistance']);return 'new B\\DestructibleByExplosionComponent('+n(v.explosion_resistance??0,0)+')';
        case 'minecraft:map_color':if(obj(v))fields(['color']);return 'new B\\MapColorComponent('+value(obj(v)?v.color:v)+')';
        case 'minecraft:flammable':if(typeof v==='boolean')return v?'new B\\FlammableComponent()':null;fields(['catch_chance_modifier','destroy_chance_modifier','lava_flammable']);return 'new B\\FlammableComponent('+n(v.catch_chance_modifier??5,0,1e6,true)+', '+n(v.destroy_chance_modifier??20,0,1e6,true)+', '+value(v.lava_flammable??false)+')';
        case 'minecraft:movable':fields(['movement_type']);return 'new B\\MovableComponent('+p(v.movement_type??'immovable')+')';
        case 'minecraft:block_entity':{fields(['dynamic_properties','container','entity_storage']);if(v.container){for(const k of Object.keys(v.container))if(!['slot_count','title','show_ui_on_interaction'].includes(k))notes.push(path+'.container.'+k+': not converted.');}notes.push(path+': implement PHP Tile/inventory/entity storage; metadata is not that gameplay implementation.');
          const showUi=v.container?.show_ui_on_interaction===undefined?true:bool(v.container.show_ui_on_interaction,path+'.container.show_ui_on_interaction');
          if(!showUi)notes.push(path+'.container.show_ui_on_interaction: sent to Bedrock 1.26.70 and later clients only; open your own form or inventory from PHP.');
          return 'new B\\BlockEntityComponent('+value(v.dynamic_properties??false)+', '+value(v.container?.slot_count??null)+', '+value(v.entity_storage??false)+', '+value(v.container?.title??null)+(showUi?'':', false')+')';}
        case 'minecraft:crafting_table':fields(['crafting_tags','table_name']);notes.push(path+': add an authoritative PHP crafting inventory/use hook.');return 'new B\\CraftingTableComponent('+value(v.crafting_tags??[])+', '+p(v.table_name??'Crafting')+')';
        case 'minecraft:replaceable':return 'new B\\ReplaceableComponent()';
        case 'minecraft:flower_pottable':return 'new B\\FlowerPottableComponent()';
        case 'minecraft:entity_fall_on':fields(['minimum_fall_distance']);return 'new B\\EntityFallOnComponent('+n(v.minimum_fall_distance??0,0)+')';
        case 'minecraft:redstone_conductivity':fields(['redstone_conductor','allows_wire_to_step_down']);notes.push(path+': Axolotl computes wire states itself and treats full, non-transparent cubes as conductors; keep redstone_conductor equal to that.');return 'new B\\RedstoneConductivityComponent('+value(bool(v.redstone_conductor??false,path))+', '+value(bool(v.allows_wire_to_step_down??true,path))+')';
        case 'minecraft:vibration_properties':notes.push(path+': sculk vibration behavior (format 1.26.60, released in Bedrock 26.70). Axolotl has no vibration system and clients do not receive it; not converted.');return null;
        case 'minecraft:neighbor_change':notes.push(path+': custom-component event filter (format 1.26.60, released in Bedrock 26.70). Override onNearbyBlockChange() in PHP instead (Axolotl does not report which side changed); not converted.');return null;
        case 'minecraft:enchantment_power_transmitter':notes.push(path+': enchanting-table power (format 1.26.60, released in Bedrock 26.70). Axolotl only counts bookshelves through air gaps, so this needs host support; not converted.');return null;
        case 'minecraft:jukebox_playlist_source':notes.push(path+': Bedrock 26.70 jukebox playlist source (format 1.26.70, Upcoming Creator Features). Jukebox playlists run on the server and Axolotl 5.53.0 has none; not converted.');return null;
      }
    }else{
      const toggles={'minecraft:allow_off_hand':'AllowOffHandComponent','minecraft:can_destroy_in_creative':'CanDestroyInCreativeComponent','minecraft:glint':'GlintComponent','minecraft:hand_equipped':'HandEquippedComponent','minecraft:liquid_clipped':'LiquidClippedComponent','minecraft:should_despawn':'ShouldDespawnComponent','minecraft:stacked_by_data':'StackedByDataComponent'};
      if(own(toggles,name)){if(obj(v))fields(['value']);return 'new I\\'+toggles[name]+'('+value(bool(obj(v)?v.value:v,path))+')';}
      switch(name){
        case 'minecraft:icon':{if(typeof v==='string')return 'new I\\IconComponent('+p(v)+')';fields(['texture','textures']);const d=v.textures??{default:v.texture};return 'new I\\IconComponent('+['default','dyed','trim','bundle_open_back','bundle_open_front'].map(k=>p(d[k]??'')).join(', ')+')';}
        case 'minecraft:food':fields(['can_always_eat','nutrition','saturation_modifier','using_converts_to']);return 'new I\\FoodComponent('+value(bool(v.can_always_eat??false,path))+', '+n(v.nutrition??0,0,100,true)+', '+saturation(v.saturation_modifier??.6)+', '+p(v.using_converts_to??'')+')';
        case 'minecraft:durability':fields(['max_durability','damage_chance']);return 'new I\\DurabilityComponent('+n(v.max_durability,1,1e6,true)+', '+n(v.damage_chance?.min??100,0,100,true)+', '+n(v.damage_chance?.max??100,0,100,true)+')';
        case 'minecraft:wearable':fields(['slot','protection','hide_player_location']);return 'new I\\WearableComponent('+p(v.slot)+', '+n(v.protection??0,0,100,true)+', '+value(v.hide_player_location??false)+')';
        case 'minecraft:enchantable':fields(['slot','value']);return 'new I\\EnchantableComponent('+p(v.slot??'none')+', '+n(v.value??0,0,1e6,true)+')';
        case 'minecraft:cooldown':fields(['category','duration','type']);return 'new I\\CooldownComponent('+p(v.category)+', '+n(v.duration,0)+', '+p(v.type??'use')+')';
        case 'minecraft:digger':fields(['use_efficiency','destroy_speeds']);notes.push(path+': implement authoritative PHP mining/tool behavior.');return 'new I\\DiggerComponent('+value(v.use_efficiency??false)+', '+value(v.destroy_speeds??[])+')';
        case 'minecraft:use_animation':if(obj(v))fields(['value']);return 'new I\\UseAnimationComponent('+p(obj(v)?v.value:v)+')';
        case 'minecraft:use_modifiers':fields(['movement_modifier','use_duration','emit_vibrations','start_sound','start_using']);return 'new I\\UseModifiersComponent('+n(v.movement_modifier??1,0,1)+', '+n(v.use_duration??0,0)+', '+value(v.emit_vibrations??false)+', '+value(v.start_sound??null)+', '+p(v.start_using??'always')+')';
        case 'minecraft:swing_sounds':fields(['attack_critical_hit','attack_hit','attack_miss']);return 'new I\\SwingSoundsComponent('+p(v.attack_critical_hit??'attack.critical')+', '+p(v.attack_hit??'attack.strong')+', '+p(v.attack_miss??'attack.nodamage')+')';
        case 'minecraft:durability_sensor':{fields(['durability_thresholds']);if(!Array.isArray(v.durability_thresholds)||!v.durability_thresholds.length)error(path+': at least one durability threshold is required.');
          const thresholds=v.durability_thresholds.map(row=>{if(!obj(row))error(path+': threshold must be an object.');for(const k of Object.keys(row))if(!['durability','particle_type','sound_event'].includes(k))notes.push(path+'.durability_thresholds.'+k+': not converted.');
            const bits=["'durability' => "+n(row.durability,0,1e6,true)];if(row.particle_type!==undefined){notes.push(path+': particle_type needs a ParticleType enum adapter; add it manually.');}if(row.sound_event!==undefined)bits.push("'sound_event' => "+p(row.sound_event));else error(path+': this adapter requires sound_event; particle-only thresholds need manual code.');return '['+bits.join(', ')+']';});
          return 'new I\\DurabilitySensorComponent(['+thresholds.join(', ')+'])';}
        case 'minecraft:rarity':if(obj(v))fields(['value']);return 'new I\\RarityComponent('+p(obj(v)?v.value:v)+')';
        case 'minecraft:fire_resistant':return 'new I\\FireResistantComponent()';
        case 'minecraft:projectile':{fields(['minimum_critical_power','projectile_entity']);
          // Format 1.26.70 changes the default minimum_critical_power from 0 to -1 (no critical hits). The PHP wrapper
          // always sends the number, so the file's default is resolved here.
          const fallback=modern?-1:0;if(v.minimum_critical_power===undefined&&modern)notes.push(path+'.minimum_critical_power: format 1.26.70 default -1 (no critical hits) written out; earlier formats default to 0.');
          const power=n(v.minimum_critical_power??fallback,-1e6,1),entity=t(v.projectile_entity);
          return 'new I\\ProjectileComponent('+(power===-1?'I\\ProjectileComponent::NO_CRITICAL_HITS':value(power))+', '+php(entity)+')';}
      }
    }
    notes.push(path+': no safe adapter; implement manually.');return null;
  }
  function saturation(v){const names={poor:.1,low:.3,normal:.6,good:.8,max:1,supernatural:1.2};return typeof v==='string'&&own(names,v)?names[v]:number(v,'saturation_modifier',0,100);}
  const json=v=>JSON.stringify(v,null,2)+'\n';
  function convert(source,options={}){
    const input=typeof source==='string'?parse(source):parse(JSON.stringify(source));
    if(!obj(input))error('Paste a complete minecraft:block or minecraft:item JSON definition.');
    const kinds=['block','item'].filter(k=>own(input,'minecraft:'+k));if(kinds.length!==1)error('Provide exactly one minecraft:block or minecraft:item definition.');
    const kind=kinds[0],data=input['minecraft:'+kind];if(!obj(data)||!obj(data.description)||!obj(data.components))error('description and components must be objects.');
    const id=identifier(data.description.identifier),cls=className(options.className??'GeneratedContent'),ns='content'+cls.toLowerCase();
    if(['vector3','axisalignedbb','raytraceresult','box','material','rendermethod','tintmethod','b','i','blockidentifier','blocktypeinfo','blockbreakinfo','itemidentifier','traitblock','slabblock','contentplugin'].includes(cls.toLowerCase()))error('Choose a class name that does not conflict with a generated import.');
    const notes=[],components=[],setup=[],methods=[],permutations=[],states=stateDefinitions(data.description.states??{}),c=data.components;
    if(kind==='block'){
      for(const [map,path] of [[c,'components'],...(data.permutations??[]).map((p,i)=>[p.components,'permutations['+i+'].components'])]){
        if(obj(map)&&obj(map['minecraft:collision_box'])){map['minecraft:collision_box']=[map['minecraft:collision_box']];notes.push(path+'.minecraft:collision_box: normalized legacy single box to an array for Minecraft 1.26.60.');}
      }
    }
    for(const k of Object.keys(input))if(!['format_version','minecraft:'+kind].includes(k))notes.push(k+': not converted.');
    for(const k of Object.keys(data))if(!['description','components','permutations'].includes(k))notes.push('minecraft:'+kind+'.'+k+': not converted.');
    for(const k of Object.keys(data.description))if(!['identifier','states','traits','menu_category'].includes(k))notes.push('description.'+k+': not converted.');
    if(data.description.menu_category)notes.push('description.menu_category: use the Customies creative category API after registration.');
    let stateProduct=Object.values(states).reduce((n,a)=>n*a.length,1);
    for(const [key,list] of Object.entries(states))setup.push('$this->addState(new \\customiesdevs\\customies\\block\\states\\BlockState('+php(key)+', '+value(list)+'));');
    if(kind==='item'&&setup.length)error('Block states belong in a block definition.');
    if(kind==='block')for(const [key,v] of Object.entries(data.description.traits??{})){
      if(!obj(v))error('description.traits.'+key+': expected an object.');
      if(!['minecraft:placement_direction','minecraft:placement_position'].includes(key)){notes.push('description.traits.'+key+': add this trait and its server connection/topology rules manually.');continue;}
      const allowed=key==='minecraft:placement_direction'?['enabled_states','y_rotation_offset','blocks_to_corner_with']:['enabled_states'];
      for(const k of Object.keys(v))if(!allowed.includes(k))notes.push('description.traits.'+key+'.'+k+': not converted.');
      const enabled=v.enabled_states;
      if(!Array.isArray(enabled)||!enabled.length)error('Traits require a nonempty enabled_states array.');
      let phpTrait=null,definitions={};
      if(key==='minecraft:placement_direction'){
        definitions={'minecraft:cardinal_direction':['south','west','north','east'],'minecraft:facing_direction':['down','up','south','north','west','east'],'minecraft:sixteen_way_rotation':Array.from({length:16},(_,i)=>i),'minecraft:corner_and_cardinal_direction':null};
        phpTrait='new \\customiesdevs\\customies\\block\\traits\\PlacementDirectionTrait('+value(enabled)+', '+number(v.y_rotation_offset??0,key,0,270,true)+', '+value(v.blocks_to_corner_with??[])+')';
      }else if(key==='minecraft:placement_position'){
        definitions={'minecraft:vertical_half':['bottom','top'],'minecraft:block_face':['down','up','south','north','west','east']};
        phpTrait='new \\customiesdevs\\customies\\block\\traits\\PlacementPositionTrait('+value(enabled)+')';
      }
      if(!phpTrait){notes.push('description.traits.'+key+': no automatic trait adapter; add this trait and server topology manually.');continue;}
      if(new Set(enabled).size!==enabled.length)error('Duplicate enabled trait states.');
      for(const name of enabled){
        if(!own(definitions,name))error(key+': unsupported enabled state '+name);
        const defs=definitions[name]===null?{'minecraft:cardinal_direction':definitions['minecraft:cardinal_direction'],'minecraft:corner':['none','inner_left','inner_right','outer_left','outer_right']}:{[name]:definitions[name]};
        for(const [k,list] of Object.entries(defs)){if(own(states,k))error('State '+k+' is already declared or supplied by another trait.');states[k]=list;stateProduct*=list.length;}
      }
      setup.push('$this->addTrait('+phpTrait+');');
    }
    if(stateProduct>65536)error('Combined states and traits exceed 65,536 authoring variants.');
    const mapped=(map,path)=>{if(!obj(map))error(path+': expected a component map.');const out=[];for(const [k,v] of Object.entries(map)){try{const expression=adapter(kind,k,v,notes,path+'.'+k,input.format_version);if(expression)out.push(expression);}catch(e){const where=path+'.'+k;error(e.message.startsWith(where)?e.message:where+': '+e.message);}}return out;};
    components.push(...mapped(c,'components'));
    if(data.permutations!==undefined){
      if(kind!=='block'||!Array.isArray(data.permutations)||data.permutations.length>256)error('Use at most 256 block permutations.');
      for(const [i,p] of data.permutations.entries()){
        if(!obj(p)||typeof p.condition!=='string')error('Permutation needs condition and components.');
        for(const k of Object.keys(p))if(!['condition','components'].includes(k))notes.push('permutations['+i+'].'+k+': not converted.');
        const list=mapped(p.components,'permutations['+i+'].components'),compiled=condition(p.condition,states);
        if(list.length)setup.push('$this->addPermutation(new \\customiesdevs\\customies\\block\\permutations\\BlockPermutation('+php(p.condition)+', '+list[0]+', ['+list.slice(1).join(', ')+']));');
        if(compiled)permutations.push({test:compiled,c:p.components});else notes.push('permutations['+i+']: condition kept for the client; server evaluation requires manual PHP (only block_state comparisons, booleans and parentheses are translated).');
      }
    }
    const scalar=(v,fallback)=>obj(v)?v.value??v.duration??fallback:v??fallback;
    const display=scalar(c['minecraft:display_name'],id);
    text(display,'display_name');let base='\\pocketmine\\item\\Item',ctor='new ItemIdentifier($id), '+php(display);
    if(kind==='block'){
      base='\\customiesdevs\\customies\\block\\TraitBlock';
      ctor='new BlockIdentifier($id), '+php(display)+', new BlockTypeInfo(new BlockBreakInfo(1.0))';
      notes.push('Server break hardness is initialized to 1.0; tune BlockBreakInfo, tool requirements, drops and explosion policy for your game.');
      function physical(name,defaultValue,render){
        let out='        $result = '+render(c[name]??defaultValue)+';\n';
        for(const p of permutations)if(own(p.c,name))out+='        if('+p.test+'){ $result = '+render(p.c[name])+'; }\n';
        return out+'        return $result;';
      }
      const localBoxes=v=>'['+boxes(v).map(b=>aabb(b.local)).join(', ')+']';
      const shapePhysical=name=>physical(name,true,localBoxes).replace('return $result;','return $this->rotatePhysicalBoxes($result);');
      methods.push('    protected function recalculateCollisionBoxes(): array {\n'+shapePhysical('minecraft:collision_box')+'\n    }');
      methods.push('    public function isSolid(): bool { return $this->isFullCube(); }');
      methods.push('    private function selectionBoxes(): array {\n'+shapePhysical('minecraft:selection_box')+'\n    }');
      function turns(v){if(!obj(v))return 0;const r=v.rotation??[0,0,0];if(r[0]!==0||r[2]!==0||JSON.stringify(v.scale??[1,1,1])!=='[1,1,1]'||['translation','rotation_pivot','scale_pivot'].some(k=>JSON.stringify(v[k]??[0,0,0])!=='[0,0,0]')){notes.push('transformation: non-Y rotation, scale, translation or custom pivots require matching PHP boxes manually.');return 0;}return ((r[1]/90)%4+4)%4;}
      let turnCode='        $turns = '+turns(c['minecraft:transformation'])+';\n';
      for(const p of permutations)if(own(p.c,'minecraft:transformation'))turnCode+='        if('+p.test+'){ $turns = '+turns(p.c['minecraft:transformation'])+'; }\n';
      methods.push(`    private function rotatePhysicalBoxes(array $boxes): array {
${turnCode}        $out = [];
        foreach($boxes as $b){
            [$x,$z,$X,$Z] = [$b->minX,$b->minZ,$b->maxX,$b->maxZ];
            for($i=0;$i<$turns;++$i){ [$x,$z,$X,$Z] = [$z,1-$X,$Z,1-$x]; }
            $out[] = new AxisAlignedBB($x,$b->minY,$z,$X,$b->maxY,$Z);
        }
        return $out;
    }`);
      methods.push(`    public function calculateIntercept(Vector3 $pos1, Vector3 $pos2): ?RayTraceResult {
        $nearest = null; $distance = INF;
        foreach($this->selectionBoxes() as $box){
            $hit = $box->offsetCopy($this->getPosition()->x, $this->getPosition()->y, $this->getPosition()->z)->calculateIntercept($pos1, $pos2);
            if($hit !== null && ($d = $hit->hitVector->distanceSquared($pos1)) < $distance){ $nearest = $hit; $distance = $d; }
        }
        return $nearest;
    }`);
      for(const [name,method,type,def] of [['minecraft:light_emission','getLightLevel','int',0],['minecraft:light_dampening','getLightFilter','int',15],['minecraft:friction','getFrictionFactor','float',.6]])methods.push('    public function '+method+'(): '+type+' {\n'+physical(name,def,x=>String(number(x,name,0,type==='int'?15:.9,type==='int')))+'\n    }');
      if(c['minecraft:replaceable'])methods.push('    public function canBeReplaced(): bool { return true; }');
    }else{
      const food=c['minecraft:food'],durability=c['minecraft:durability'],wearable=c['minecraft:wearable'];
      if(c['minecraft:durability_sensor']&&!durability)error('durability_sensor requires minecraft:durability.');
      if(food&&(durability||wearable))error('Combining Food and Durable/Armor requires a custom PHP base class; split the item or implement that class manually.');
      if(wearable){
        const slots={'slot.armor.head':'HEAD','slot.armor.chest':'CHEST','slot.armor.legs':'LEGS','slot.armor.feet':'FEET'};
        if(!own(slots,wearable.slot))error('Automatic armor generation supports head, chest, legs and feet slots.');
        base='\\pocketmine\\item\\Armor';ctor+=', new \\pocketmine\\item\\ArmorTypeInfo('+number(wearable.protection??0,'protection',0,100,true)+', '+number(durability?.max_durability??256,'max_durability',1,1e6,true)+', \\pocketmine\\inventory\\ArmorInventory::SLOT_'+slots[wearable.slot]+')';
        notes.push('Armor needs matching resource-pack attachables, material, textures and animation; the generator does not synthesize those assets.');
      }else if(durability){base='\\pocketmine\\item\\Durable';methods.push('    public function getMaxDurability(): int { return '+number(durability.max_durability,'max_durability',1,1e6,true)+'; }');}
      else if(food){base='\\pocketmine\\item\\Food';methods.push('    public function getFoodRestore(): int { return '+number(food.nutrition??0,'nutrition',0,100,true)+'; }','    public function getSaturationRestore(): float { return '+(Number(food.nutrition??0)*saturation(food.saturation_modifier??.6)*2)+'; }','    public function requiresHunger(): bool { return '+value(!(food.can_always_eat??false))+'; }');
        if(food.using_converts_to){methods.push('    public function getResidue(): \\pocketmine\\item\\Item { return \\pocketmine\\item\\StringToItemParser::getInstance()->parse('+php(food.using_converts_to)+') ?? \\pocketmine\\item\\VanillaItems::AIR(); }');notes.push('Ensure using_converts_to resolves through StringToItemParser before players consume this item.');}
      }
      const stack=number(scalar(c['minecraft:max_stack_size'],food?64:(durability||wearable?1:64)),'max_stack_size',1,64,true);
      if((durability||wearable)&&stack!==1)error('Durable items and armor must have stack size 1.');
      methods.push('    public function getMaxStackSize(): int { return '+stack+'; }');
      if(c['minecraft:fuel']!==undefined)methods.push('    public function getFuelTime(): int { return '+Math.round(number(scalar(c['minecraft:fuel'],0),'fuel',.05,1e6)*20)+'; }');
      if(c['minecraft:damage']!==undefined)methods.push('    public function getAttackPoints(): int { return '+number(scalar(c['minecraft:damage'],0),'damage',0,32767,true)+'; }');
      for(const k of Object.keys(c))if(['minecraft:cooldown','minecraft:durability_sensor','minecraft:use_modifiers','minecraft:fire_resistant','minecraft:storage_weight_limit'].includes(k))notes.push('components.'+k+': client metadata converted; implement the matching authoritative PHP action/policy.');
    }
    const imports=`use customiesdevs\\customies\\block\\component as B;
use customiesdevs\\customies\\item\\component as I;
use customiesdevs\\customies\\block\\properties\\{Box, Material, RenderMethod, TintMethod};
use pocketmine\\math\\{Vector3, AxisAlignedBB, RayTraceResult};
use pocketmine\\block\\{BlockIdentifier, BlockTypeInfo, BlockBreakInfo};
use pocketmine\\item\\ItemIdentifier;`;
    const itemTraits=kind==='item'?' implements \\customiesdevs\\customies\\item\\ItemComponents':'',traits=kind==='item'?'    use \\customiesdevs\\customies\\item\\ItemComponentsTrait;\n':'';
    let code=`<?php\ndeclare(strict_types=1);\nnamespace ${ns};\n\n${imports}\n\nfinal class ${cls} extends ${base}${itemTraits} {\n${traits}    public function __construct(int $id){\n${setup.map(x=>'        '+x).join('\n')}\n        parent::__construct(${ctor});\n${components.map(x=>'        $this->addComponent('+x+');').join('\n')}\n    }\n${methods.join('\n')}\n}\n`;
    const title=kind==='block'?'Block':'Item',factory='\\customiesdevs\\customies\\'+kind+'\\Customies'+title+'Factory';
    const files={'plugin.yml':`name: ${cls}Plugin\nmain: ${ns}\\ContentPlugin\nsrc-namespace-prefix: ${ns}\nversion: 1.0.0\napi: 5.51.0\nload: POSTWORLD\ndepend: [Customies-Axolotl]\n`,['src/'+cls+'.php']:code,'src/ContentPlugin.php':`<?php\ndeclare(strict_types=1);\nnamespace ${ns};\nfinal class ContentPlugin extends \\pocketmine\\plugin\\PluginBase {\n    public function onLoad(): void {\n        $id = \\pocketmine\\${kind}\\${title}TypeIds::newId();\n        ${factory}::getInstance()->register${title}(static fn() => new ${cls}($id), ${php(id)});\n    }\n}\n`,'source.json':json(input)};
    const report={kind,identifier:id,class:ns+'\\'+cls,state_combinations:stateProduct,converted_components:components.length,review:notes};
    files['conversion-report.json']=json(report);files['README.txt']='Target: Customies 1.12.0, Axolotl 5.53.0, Minecraft 26.70 (plugin api 5.51.0, so Axolotl 5.51 and 5.52 hosts on Minecraft 26.60 load it too).\nReview conversion-report.json. Component metadata is not a replacement for server gameplay.\nAdd required PNGs/geometries/attachables to a resource pack, run PHP host tests, then test a Bedrock client.\n';
    return {files,report};
  }
  function generate(options){
    const kind=options.kind??'block',preset=options.preset??'cube',id=identifier(options.identifier??'mycontent:prism'),texture=options.texture??id.replaceAll(':','_').replaceAll('/','_'),name=options.name??'Prism';
    if(!['block','item'].includes(kind))error('Choose item or block.');if(!/^[a-z0-9_]+$/.test(texture))error('Texture key must use lowercase letters, digits and underscores.');
    const c={'minecraft:display_name':text(name,'name')},description={identifier:id};
    if(kind==='item'){
      if(!['basic','food','durable','armor'].includes(preset))error('Choose an item preset.');
      c['minecraft:icon']=texture;c['minecraft:max_stack_size']=number(Number(options.stack??(['armor','durable'].includes(preset)?1:64)),'stack',1,64,true);
      if(preset==='food'){c['minecraft:food']={nutrition:number(Number(options.nutrition??6),'nutrition',0,100,true),saturation_modifier:number(Number(options.saturation??.6),'saturation',0,100)};c['minecraft:use_animation']='eat';c['minecraft:use_modifiers']={use_duration:1.6,movement_modifier:.35};}
      if(['durable','armor'].includes(preset))c['minecraft:durability']={max_durability:number(Number(options.durability??256),'durability',1,1e6,true)};
      if(preset==='durable')c['minecraft:damage']=number(Number(options.damage??5),'damage',0,32767,true);
      if(preset==='armor')c['minecraft:wearable']={slot:options.slot??'slot.armor.head',protection:number(Number(options.protection??2),'protection',0,100,true)};
    }else{
      if(!['cube','cardinal','slab'].includes(preset))error('Choose a block preset.');
      c['minecraft:geometry']='minecraft:geometry.full_block';c['minecraft:material_instances']={'*':{texture,render_method:'opaque'}};c['minecraft:collision_box']=true;c['minecraft:selection_box']=true;
      c['minecraft:destructible_by_mining']={base_time_to_destroy:1.5*number(Number(options.hardness??1),'hardness',0,100)};
      c['minecraft:light_emission']=number(Number(options.light??0),'light',0,15,true);
      if(preset==='cardinal')description.traits={'minecraft:placement_direction':{enabled_states:['minecraft:cardinal_direction']}};
    }
    const source={format_version:'1.26.70',['minecraft:'+kind]:{description,components:c}};
    if(options.states){if(kind!=='block'||preset==='slab')error('Additional states are available for cube/cardinal blocks; use the converter for a custom slab subclass.');description.states=stateDefinitions(parse(options.states));}
    if(options.components){const extra=parse(options.components);if(!obj(extra))error('Extra components must be a JSON object.');if(preset==='slab')error('Use the converter for custom slab component overrides.');Object.assign(c,extra);}
    if(kind==='block'&&preset==='cardinal')source['minecraft:block'].permutations=['north','west','south','east'].map((d,i)=>({condition:"q.block_state('minecraft:cardinal_direction') == '"+d+"'",components:{'minecraft:transformation':{rotation:[0,i*90,0]}}}));
    const result=convert(source,{className:options.className??'PrismContent'}),files=result.files;
    if(kind==='block'&&preset==='slab'){
      const cls=options.className??'PrismContent',ns='content'+cls.toLowerCase(),geo='geometry.'+texture;
      files['src/'+cls+'.php']=`<?php\ndeclare(strict_types=1);\nnamespace ${ns};\nuse customiesdevs\\customies\\block\\{SlabBlock, preset\\BlockPresets};\nuse customiesdevs\\customies\\block\\component as B;\nuse customiesdevs\\customies\\block\\properties\\Material;\nuse pocketmine\\block\\{BlockIdentifier, BlockTypeInfo, BlockBreakInfo};\nfinal class ${cls} extends SlabBlock {\n    public function __construct(int $id){\n        BlockPresets::slab($this, ${php(geo+'.bottom')}, ${php(geo+'.top')});\n        $this->addComponent(new B\\MaterialInstancesComponent([new Material('*', ${php(texture)})]));\n        $this->addComponent(new B\\DestructibleByMiningComponent(1.5));\n        parent::__construct(new BlockIdentifier($id), ${php(name)}, new BlockTypeInfo(new BlockBreakInfo(1.0)));\n    }\n}\n`;
      for(const half of ['bottom','top'])files['resource_pack/models/blocks/'+texture+'_'+half+'.geo.json']=json({format_version:'1.12.0','minecraft:geometry':[{description:{identifier:geo+'.'+half,texture_width:16,texture_height:16,visible_bounds_width:2,visible_bounds_height:2,visible_bounds_offset:[0,.5,0]},bones:[{name:'root',pivot:[0,0,0],cubes:[{origin:[-8,half==='top'?8:0,-8],size:[16,8,16],uv:[0,0]}]}]}]});
      delete files['source.json'];result.report.state_combinations=4;result.report.review.push('Slab preset uses SlabBlock for merging, saved-state migration, physical half boxes and two-item double drops.');
    }
    const uuid=()=>{if(root.crypto?.randomUUID)return root.crypto.randomUUID();return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g,c=>{const r=Math.floor(Math.random()*16);return (c==='x'?r:(r&3)|8).toString(16);});};
    files['resource_pack/manifest.json']=json({format_version:2,header:{name:name+' resources',description:'Resources for '+id,uuid:uuid(),version:[1,0,0],min_engine_version:[1,26,60]},modules:[{type:'resources',uuid:uuid(),version:[1,0,0]}]});
    files['resource_pack/textures/'+(kind==='item'?'item_texture':'terrain_texture')+'.json']=json({resource_pack_name:name,texture_name:kind==='item'?'atlas.items':'atlas.terrain',texture_data:{[texture]:{textures:'textures/'+(kind==='item'?'items':'blocks')+'/'+texture}}});
    result.report.review.push('Required asset: resource_pack/textures/'+(kind==='item'?'items':'blocks')+'/'+texture+'.png (supply your own artwork).');
    const classPath='src/'+(options.className??'PrismContent')+'.php';
    if(kind==='block'){const hardness=number(Number(options.hardness??1),'hardness',0,100);files[classPath]=files[classPath].replace('new BlockBreakInfo(1.0)','new BlockBreakInfo('+hardness+')');result.report.review=result.report.review.map(note=>note.startsWith('Server break hardness is initialized')?'Server hardness is '+hardness+'. Review tool requirements, drops, mining component overrides and explosion policy.':note);
      if(preset==='slab'){const light=number(Number(options.light??0),'light',0,15,true);files[classPath]=files[classPath].replace('new B\\DestructibleByMiningComponent(1.5)','new B\\DestructibleByMiningComponent('+(hardness*1.5)+')');files[classPath]=files[classPath].replace('BlockPresets::slab($this,',' $this->addComponent(new B\\LightEmissionComponent('+light+'));\n        BlockPresets::slab($this,');files[classPath]=files[classPath].replace(/\n}\n$/,()=> '\n    public function getLightLevel(): int { return '+light+'; }\n}\n');}
    }
    if(options.lore){const lore=String(options.lore).split(/\r?\n/).map(s=>text(s,'lore'));if(lore.length>16)error('Use at most 16 lore lines.');
      // Insert through a method override for block items, or directly after item component setup.
      if(kind==='block')files[classPath]=files[classPath].replace(/\n}\n$/,()=> '\n    public function asItem(): \\pocketmine\\item\\Item { return parent::asItem()->setLore('+value(lore)+'); }\n}\n');
      else files[classPath]=files[classPath].replace(/parent::__construct\([^\n]+\);/,match=>match+'\n        $this->setLore('+value(lore)+');');
    }
    files['conversion-report.json']=json(result.report);return result;
  }
  // Small uncompressed ZIP writer: UTF-8 names/content, no network or third-party runtime.
  function zip(files){
    const enc=new TextEncoder(),chunks=[],central=[];let offset=0;
    const header=(length)=>{const a=new Uint8Array(length);return [a,new DataView(a.buffer)];};
    const crc=data=>{let n=0xffffffff;for(const byte of data){n^=byte;for(let k=0;k<8;k++)n=(n>>>1)^((n&1)?0xedb88320:0);}return (n^0xffffffff)>>>0;};
    for(const [path,text] of Object.entries(files)){
      if(path.startsWith('/')||path.split('/').some(p=>p==='..'))error('Unsafe archive path.');
      const name=enc.encode(path),data=text instanceof Uint8Array?text:enc.encode(text),sum=crc(data),[a,v]=header(30+name.length);v.setUint32(0,0x04034b50,true);v.setUint16(4,20,true);v.setUint16(6,0x800,true);v.setUint32(14,sum,true);v.setUint32(18,data.length,true);v.setUint32(22,data.length,true);v.setUint16(26,name.length,true);a.set(name,30);chunks.push(a,data);
      const [b,w]=header(46+name.length);w.setUint32(0,0x02014b50,true);w.setUint16(4,20,true);w.setUint16(6,20,true);w.setUint16(8,0x800,true);w.setUint32(16,sum,true);w.setUint32(20,data.length,true);w.setUint32(24,data.length,true);w.setUint16(28,name.length,true);w.setUint32(42,offset,true);b.set(name,46);central.push(b);offset+=a.length+data.length;
    }
    const start=offset;chunks.push(...central);for(const b of central)offset+=b.length;
    const [end,v]=header(22);v.setUint32(0,0x06054b50,true);v.setUint16(8,central.length,true);v.setUint16(10,central.length,true);v.setUint32(12,offset-start,true);v.setUint32(16,start,true);chunks.push(end);
    const out=new Uint8Array(offset+22);let at=0;for(const b of chunks){out.set(b,at);at+=b.length;}return out;
  }
  // Geometry texture checker. Finds the causes of "glitchy" custom block and item textures in .geo.json files:
  // stretched or out-of-texture UVs, coincident faces that z-fight (flicker), zero-area faces and oversized block
  // models. Block repairs write position-based UVs, as Blockbench's relative auto-UV exports them.
  const FACES=['north','south','east','west','up','down'];
  const FACE_AXES={north:[2,-1],south:[2,1],west:[0,-1],east:[0,1],down:[1,-1],up:[1,1]};
  const EPS=1e-4;
  const near=(a,b)=>Math.abs(a-b)<=EPS;
  const fmt=n=>String(Math.round(n*1000)/1000);
  function tileSpan(a,b){if(b-a>=16)return [0,16];const shift=16*Math.floor(a/16+EPS);a-=shift;b-=shift;if(b>16){a=16-(b-a);b=16;}return [a,b];}
  /** Position-based UV for one face: the part of a 16×16 texture matching where the face sits in the block. */
  function faceUv(face,origin,size){
    const [ox,oy,oz]=origin,[sx,sy,sz]=size;let [v0,v1]=tileSpan(16-(oy+sy),16-oy),u0,u1;
    if(face==='north')[u0,u1]=tileSpan(ox+8,ox+sx+8);
    else if(face==='south')[u0,u1]=tileSpan(8-ox-sx,8-ox);
    else if(face==='west')[u0,u1]=tileSpan(oz+8,oz+sz+8);
    else if(face==='east')[u0,u1]=tileSpan(8-oz-sz,8-oz);
    else{[u0,u1]=tileSpan(8-ox-sx,8-ox);[v0,v1]=face==='up'?tileSpan(oz+8,oz+sz+8):tileSpan(8-oz-sz,8-oz);return {uv:[u1,v1],uv_size:[u0-u1,v0-v1]};}
    return {uv:[u0,v0],uv_size:[u1-u0,v1-v0]};
  }
  function pair(v,path){if(!Array.isArray(v)||v.length!==2)error(path+': use two numbers.');return v.map(x=>number(x,path));}
  const faceDims=(face,size)=>face==='north'||face==='south'?[size[0],size[1]]:face==='east'||face==='west'?[size[2],size[1]]:[size[0],size[2]];
  const rotated=r=>Array.isArray(r)&&r.some(x=>Number(x)!==0);
  function geometryList(doc){
    if(!obj(doc))error('Expected a geometry JSON object.');
    const list=[];
    if(own(doc,'minecraft:geometry')){
      if(!Array.isArray(doc['minecraft:geometry']))error('minecraft:geometry: expected an array of geometries.');
      doc['minecraft:geometry'].forEach((node,i)=>{if(!obj(node))error(`minecraft:geometry[${i}]: expected an object.`);const d=obj(node.description)?node.description:{};
        list.push({id:typeof d.identifier==='string'?d.identifier:'geometry #'+(i+1),width:number(d.texture_width??16,'texture_width',1,8192),height:number(d.texture_height??16,'texture_height',1,8192),node});});
    }else for(const [key,node] of Object.entries(doc))if(key.startsWith('geometry.')&&obj(node))list.push({id:key.split(':')[0],width:number(node.texturewidth??64,'texturewidth',1,8192),height:number(node.textureheight??64,'textureheight',1,8192),node,legacy:true});
    if(!list.length)error('No geometry found. Use a .geo.json file with "minecraft:geometry" (format 1.12.0 or later) or legacy "geometry.*" keys.');
    return list;
  }
  /** Flattens cubes with the transform they share with other cubes (rotated ancestor bones and cube rotation). */
  function cubesOf(geometry){
    const bones=geometry.node.bones??[];if(!Array.isArray(bones))error(geometry.id+': bones must be an array.');
    const byName=new Map(bones.filter(obj).map(b=>[b.name,b])),out=[];
    bones.forEach((bone,b)=>{
      if(!obj(bone))error(`${geometry.id}: bone ${b+1} must be an object.`);
      const chain=[];for(let at=bone,depth=0;at&&depth<64;at=byName.get(at.parent),depth++)if(rotated(at.rotation))chain.unshift([at.rotation,at.pivot??[0,0,0]]);
      const cubes=bone.cubes??[];if(!Array.isArray(cubes))error(`${geometry.id} › ${bone.name??b}: cubes must be an array.`);
      cubes.forEach((cube,c)=>{
        const where=`${geometry.id} › ${bone.name??'bone '+(b+1)} › cube ${c+1}`;if(!obj(cube))error(where+': expected an object.');
        const origin=vector(cube.origin??[0,0,0],where+'.origin'),size=vector(cube.size??[0,0,0],where+'.size'),inflate=number(cube.inflate??0,where+'.inflate',-64,64);
        const lo=origin.map((o,i)=>Math.min(o,o+size[i])),hi=origin.map((o,i)=>Math.max(o,o+size[i]));
        const key=JSON.stringify(rotated(cube.rotation)?[...chain,[cube.rotation,cube.pivot??[0,0,0]]]:chain);
        out.push({where,cube,bone,lo,hi,size:hi.map((h,i)=>h-lo[i]),outerLo:lo.map(x=>x-inflate),outerHi:hi.map(x=>x+inflate),key,rotated:key!=='[]'});
      });
    });
    return out;
  }
  const facesOf=c=>Array.isArray(c.cube.uv)||c.cube.uv===undefined?FACES:FACES.filter(f=>obj(c.cube.uv)&&obj(c.cube.uv[f]));
  const plane=(c,face)=>{const [axis,sign]=FACE_AXES[face];return sign>0?c.outerHi[axis]:c.outerLo[axis];};
  const others=axis=>[0,1,2].filter(k=>k!==axis);
  function inspect(doc,mode){
    const findings=[],stats={geometries:0,cubes:0,faces:0},boxes=[];
    const add=(level,where,message,fix='')=>findings.push({level,where,message,fix});
    for(const geometry of geometryList(doc)){
      stats.geometries++;const cubes=cubesOf(geometry),flagged=new Set();
      const scale=[geometry.width/16,geometry.height/16];
      if(mode==='block'&&geometry.width!==geometry.height)add('warning',geometry.id,`texture_width ${geometry.width} and texture_height ${geometry.height} differ; block textures are square, so every face is stretched on one axis.`);
      for(const c of cubes){
        stats.cubes++;const faces=facesOf(c);stats.faces+=faces.length;
        if(Array.isArray(c.cube.uv)||c.cube.uv===undefined){
          const [u,v]=Array.isArray(c.cube.uv)?c.cube.uv.map((x,i)=>number(x,c.where+'.uv['+i+']')):[0,0],[sx,sy,sz]=c.size,w=2*(sx+sz),h=sz+sy;
          if(u<-EPS||v<-EPS||u+w>geometry.width+EPS||v+h>geometry.height+EPS){add('error',c.where,`Box UV needs a ${fmt(w)}×${fmt(h)} area at [${fmt(u)}, ${fmt(v)}], outside the ${geometry.width}×${geometry.height} texture. Faces sample transparent or wrapped texels.`,mode==='block'?'uv':'');flagged.add(c);}
          for(const face of FACES){const [dw,dh]=faceDims(face,c.size);if(dw<=EPS||dh<=EPS){add('warning',c.where+' › '+face,'Zero-area face: the cube is flat on this axis. It draws nothing useful and can flicker.','zero');flagged.add(c);}}
          continue;
        }
        for(const face of faces){
          const where=c.where+' › '+face,f=c.cube.uv[face],[dw,dh]=faceDims(face,c.size);
          if(dw<=EPS||dh<=EPS){add('warning',where,'Zero-area face: the cube is flat on this axis. It draws nothing useful and can flicker.','zero');flagged.add(c);continue;}
          const uv=pair(f.uv??[0,0],where+'.uv'),size=f.uv_size===undefined?null:pair(f.uv_size,where+'.uv_size');
          if(!size){add('warning',where,'No uv_size. Add one so the face maps one texel per pixel.',mode==='block'?'uv':'');flagged.add(c);continue;}
          const lo=[Math.min(uv[0],uv[0]+size[0]),Math.min(uv[1],uv[1]+size[1])],hi=[Math.max(uv[0],uv[0]+size[0]),Math.max(uv[1],uv[1]+size[1])];
          if(lo[0]<-EPS||lo[1]<-EPS||hi[0]>geometry.width+EPS||hi[1]>geometry.height+EPS){add('error',where,`UV [${fmt(lo[0])}, ${fmt(lo[1])}]–[${fmt(hi[0])}, ${fmt(hi[1])}] reaches outside the ${geometry.width}×${geometry.height} texture; the face shows transparent or neighbouring atlas texels.`,mode==='block'?'uv':'');flagged.add(c);continue;}
          let expected=mode==='block'?[Math.min(dw,16)*scale[0],Math.min(dh,16)*scale[1]]:[dw,dh];
          if([90,270].includes(Number(f.uv_rotation)))expected=[expected[1],expected[0]];
          const actual=size.map(Math.abs);
          if(!near(actual[0],expected[0])||!near(actual[1],expected[1])){
            const ratio=[actual[0]/expected[0],actual[1]/expected[1]].map(r=>r>1?fmt(r)+'× squeezed':r<1?fmt(1/r)+'× stretched':'1:1');
            add(mode==='block'?'warning':'info',where,`UV area ${fmt(actual[0])}×${fmt(actual[1])} on a ${fmt(dw)}×${fmt(dh)} face (expected ${fmt(expected[0])}×${fmt(expected[1])}): texels are ${ratio[0]} horizontally, ${ratio[1]} vertically.`,mode==='block'?'uv':'');flagged.add(c);
          }
          if(mode==='block'&&(dw>16||dh>16))add('info',where,`Face is ${fmt(dw)}×${fmt(dh)} pixels. Bedrock does not tile block textures, so texels on this face are larger than 1/16 block.`);
        }
      }
      // A flat cube with both opposite faces: with back-face culling off (alpha_test, blend) the two faces z-fight.
      for(const c of cubes)for(const [front,back] of [['north','south'],['west','east'],['down','up']]){
        const axis=FACE_AXES[front][0];
        if(c.size[axis]<=EPS&&facesOf(c).includes(front)&&facesOf(c).includes(back)&&faceDims(front,c.size).every(d=>d>EPS)){add('warning',c.where+' › '+back,`Flat cube with both ${front} and ${back} faces in the same place. Materials without back-face culling (alpha_test, blend) show both and they flicker; one face is enough.`,'duplicate');flagged.add(c);}
      }
      // Coincident faces of cubes that share a transform.
      for(let i=0;i<cubes.length;i++)for(let j=i+1;j<cubes.length;j++){
        const a=cubes[i],b=cubes[j];if(a.key!==b.key)continue;
        for(const face of FACES){
          if(!facesOf(a).includes(face)||!facesOf(b).includes(face)||!near(plane(a,face),plane(b,face)))continue;
          const axes=others(FACE_AXES[face][0]),overlap=axes.every(k=>Math.min(a.outerHi[k],b.outerHi[k])-Math.max(a.outerLo[k],b.outerLo[k])>EPS);
          if(!overlap)continue;
          const aInB=axes.every(k=>b.outerLo[k]<=a.outerLo[k]+EPS&&a.outerHi[k]<=b.outerHi[k]+EPS),bInA=axes.every(k=>a.outerLo[k]<=b.outerLo[k]+EPS&&b.outerHi[k]<=a.outerHi[k]+EPS);
          add(aInB||bInA?'warning':'error',a.where+' › '+face,`Same plane and direction as ${b.where} › ${face}: the two faces z-fight (flicker as the camera moves).${aInB||bInA?' One covers the other, so the covered face can be removed.':' They only partly overlap: split one cube so the faces just touch, or move one by at least 0.01.'}`,aInB||bInA?'duplicate':'');flagged.add(a);flagged.add(b);
        }
      }
      // Faces buried inside another cube: invisible for opaque materials, but visible through alpha_test/blend texels.
      let buried=0;
      for(const a of cubes)for(const face of facesOf(a)){
        const [axis,sign]=FACE_AXES[face],p=plane(a,face),axes=others(axis);
        if(cubes.some(b=>b!==a&&b.key===a.key&&(sign>0?b.outerLo[axis]<=p+EPS&&b.outerHi[axis]>p+EPS:b.outerHi[axis]>=p-EPS&&b.outerLo[axis]<p-EPS)&&axes.every(k=>b.outerLo[k]<=a.outerLo[k]+EPS&&a.outerHi[k]<=b.outerHi[k]+EPS)))buried++;
      }
      if(buried)add('info',geometry.id,`${buried} face(s) lie inside another cube. They are hidden on opaque materials but show through alpha_test or blend textures (and alpha_test turns off back-face culling).`,'buried');
      if(mode==='block'&&cubes.length){
        const lo=[0,1,2].map(k=>Math.min(...cubes.map(c=>c.outerLo[k]))),hi=[0,1,2].map(k=>Math.max(...cubes.map(c=>c.outerHi[k]))),base=[[-8,8],[0,16],[-8,8]];
        ['X','Y','Z'].forEach((axis,k)=>{
          if(hi[k]-lo[k]>30+EPS)add('error',geometry.id,`The model is ${fmt(hi[k]-lo[k])} pixels along ${axis}. Block models are limited to 30 × 30 × 30 pixels.`);
          if(lo[k]<-30-EPS||hi[k]>30+EPS)add('error',geometry.id,`The model reaches ${fmt(lo[k])} to ${fmt(hi[k])} on ${axis}; block models must stay within 30 pixels of the bottom-centre origin.`);
          if(Math.min(hi[k],base[k][1])-Math.max(lo[k],base[k][0])<Math.min(1,hi[k]-lo[k])-EPS)add('error',geometry.id,`No part of the model overlaps the base block on ${axis} by at least one pixel, so the client rejects it.`);
        });
        if(cubes.some(c=>c.rotated))add('info',geometry.id,'Rotated cubes are checked in their own rotated space; size limits use their unrotated bounds.');
      }
      for(const c of cubes)boxes.push({box:[(8-c.outerHi[0])/16,c.outerLo[1]/16,(c.outerLo[2]+8)/16,(8-c.outerLo[0])/16,c.outerHi[1]/16,(c.outerHi[2]+8)/16],flagged:flagged.has(c),rotated:c.rotated});
    }
    const count=level=>findings.filter(f=>f.level===level).length;
    return {findings,stats,boxes,summary:{errors:count('error'),warnings:count('warning'),info:count('info')}};
  }
  /** Applies the selected repairs to a copy of the document. */
  function repairModel(doc,mode,options){
    const copy=structuredClone(doc),changes=[];let keptBoxUv=0;
    for(const geometry of geometryList(copy)){
      const cubes=cubesOf(geometry),scale=[geometry.width/16,geometry.height/16];
      const positioned=(face,c)=>{const t=faceUv(face,c.lo,c.size);return {uv:t.uv.map((x,i)=>x*scale[i]),uv_size:t.uv_size.map((x,i)=>x*scale[i])};};
      // Removing one face needs per-face UV. Block box UVs are converted to position-based faces; entity box UVs are
      // artwork layouts, so those cubes are left alone and reported.
      const editable=c=>{
        if(obj(c.cube.uv))return c.cube.uv;
        if(mode!=='block'){keptBoxUv++;return null;}
        c.cube.uv=Object.fromEntries(FACES.filter(f=>faceDims(f,c.size).every(d=>d>EPS)).map(f=>[f,positioned(f,c)]));
        changes.push(c.where+': box UV converted to position-based per-face UV');return c.cube.uv;
      };
      const remove=(c,face,why)=>{const map=editable(c);if(!map||!map[face])return;delete map[face];changes.push(c.where+' › '+face+': '+why);};
      if(options.zero)for(const c of cubes)for(const face of facesOf(c))if(faceDims(face,c.size).some(d=>d<=EPS)){
        if(obj(c.cube.uv))remove(c,face,'removed zero-area face');else if(mode==='block')editable(c);
      }
      if(mode==='block'&&options.uv!=='none')for(const c of cubes){
        if(!obj(c.cube.uv)){editable(c);continue;}
        for(const face of FACES){
          const f=c.cube.uv[face];if(!obj(f))continue;const [dw,dh]=faceDims(face,c.size);if(dw<=EPS||dh<=EPS)continue;
          let bad=options.uv==='all'||!Array.isArray(f.uv_size)||f.uv_size.length!==2;
          if(!bad){const uv=Array.isArray(f.uv)&&f.uv.length===2?f.uv:[0,0],size=f.uv_size.map(Math.abs),rot=[90,270].includes(Number(f.uv_rotation)),expected=[Math.min(dw,16)*scale[0],Math.min(dh,16)*scale[1]];
            const lo=[0,1].map(i=>Math.min(uv[i],uv[i]+f.uv_size[i])),hi=[0,1].map(i=>Math.max(uv[i],uv[i]+f.uv_size[i]));
            bad=!near(size[0],expected[rot?1:0])||!near(size[1],expected[rot?0:1])||lo.some(x=>x<-EPS)||hi[0]>geometry.width+EPS||hi[1]>geometry.height+EPS;}
          if(!bad)continue;
          const t=positioned(face,c);f.uv=t.uv;f.uv_size=t.uv_size;delete f.uv_rotation;changes.push(c.where+' › '+face+': position-based UV '+JSON.stringify(t.uv)+' size '+JSON.stringify(t.uv_size));
        }
      }
      if(options.duplicates){
        for(const c of cubes)for(const [front,back] of [['north','south'],['west','east'],['down','up']]){
          if(c.size[FACE_AXES[front][0]]<=EPS&&facesOf(c).includes(front)&&facesOf(c).includes(back))remove(c,back,`removed, back-to-back with the ${front} face of this flat cube`);
        }
        // A face covered by a coplanar, same-facing face of another cube with the same transform.
        for(let i=0;i<cubes.length;i++){const a=cubes[i];
          for(const face of FACES){
            if(!facesOf(a).includes(face))continue;const axes=others(FACE_AXES[face][0]);
            const j=cubes.findIndex((b,j)=>j!==i&&b.key===a.key&&facesOf(b).includes(face)&&near(plane(a,face),plane(b,face))&&axes.every(k=>b.outerLo[k]<=a.outerLo[k]+EPS&&a.outerHi[k]<=b.outerHi[k]+EPS)&&(j<i||!axes.every(k=>near(b.outerLo[k],a.outerLo[k])&&near(b.outerHi[k],a.outerHi[k]))));
            if(j>=0)remove(a,face,'removed, covered by '+cubes[j].where);
          }
        }
      }
      if(options.buried)for(const a of cubes)for(const face of facesOf(a)){
        const [axis,sign]=FACE_AXES[face],p=plane(a,face),axes=others(axis);
        const inside=cubes.find(b=>b!==a&&b.key===a.key&&(sign>0?b.outerLo[axis]<=p+EPS&&b.outerHi[axis]>p+EPS:b.outerHi[axis]>=p-EPS&&b.outerLo[axis]<p-EPS)&&axes.every(k=>b.outerLo[k]<=a.outerLo[k]+EPS&&a.outerHi[k]<=b.outerHi[k]+EPS));
        if(inside)remove(a,face,'removed, inside '+inside.where);
      }
      for(const c of cubes)if(obj(c.cube.uv)&&!Object.keys(c.cube.uv).length){const list=c.bone.cubes;list.splice(list.indexOf(c.cube),1);changes.push(c.where+': removed, no faces left');}
    }
    if(keptBoxUv)changes.push(`Skipped ${keptBoxUv} face edit(s) on box-UV cubes. Entity box UVs are artwork layouts; switch those cubes to per-face UV in Blockbench to remove single faces.`);
    return {doc:copy,changes};
  }
  /**
   * Checks a .geo.json document and, unless options.repair is false, writes a repaired copy.
   * options.mode: 'block' (16×16 block textures, the default) or 'entity' (items, attachables, entities).
   * options.uv: 'problems' (default), 'all' or 'none'; options.duplicates/zero default true; options.buried defaults false.
   */
  function checkModel(source,options={}){
    const doc=typeof source==='string'?parse(source,1024,400000):source,mode=options.mode==='entity'?'entity':'block';
    const before=inspect(doc,mode),repair=options.repair===false?null:repairModel(doc,mode,{uv:['all','none'].includes(options.uv)?options.uv:'problems',duplicates:options.duplicates!==false,zero:options.zero!==false,buried:options.buried===true});
    const edited=!!repair&&repair.changes.some(c=>!c.startsWith('Skipped ')),after=edited?inspect(repair.doc,mode):before;
    const name=String(options.fileName||'model.geo.json').split(/[\\/]/).pop().replace(/[^\w.-]+/g,'_').replace(/(\.geo)?\.json$/i,'')||'model';
    const report={mode,stats:before.stats,before:before.summary,after:after.summary,findings:before.findings,remaining:after.findings,changes:repair?repair.changes:[]};
    const files={'model-report.json':JSON.stringify(report,null,2)+'\n'};
    // Blockbench-style layout: one line per number array.
    if(edited)files['fixed/'+name+'.geo.json']=JSON.stringify(repair.doc,null,'\t').replace(/\[\s+([-\d.e+,\s]*?)\s+\]/g,(m,inner)=>'['+inner.split(/,\s*/).join(', ')+']')+'\n';
    return {report,files,boxes:before.boxes};
  }
  const api={parse,visualize,bounds,rotate,condition,adapter,identifier,className,value,php,stateDefinitions,convert,generate,zip,checkModel,faceUv};
  if(typeof module!=='undefined'&&module.exports)module.exports=api;root.CustomiesAuthoring=api;
})(typeof globalThis!=='undefined'?globalThis:this);
