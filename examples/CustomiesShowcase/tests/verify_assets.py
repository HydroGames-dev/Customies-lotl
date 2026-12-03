from pathlib import Path
import json, struct, uuid
BASE=Path(__file__).resolve().parents[1];PACK=BASE/'resource_pack'
def check(ok,message):
    if not ok:raise AssertionError(message)
# Chat formatting and translated names must remain valid UTF-8 on the wire.
for path in (BASE/'src').glob('*.php'):path.read_bytes().decode('utf-8')
for path in PACK.rglob('*.json'):
    json.loads(path.read_text(encoding='utf-8'))
manifest=json.loads((PACK/'manifest.json').read_text())
check(manifest['format_version']==2,'Manifest format')
check(uuid.UUID(manifest['header']['uuid'])!=uuid.UUID(manifest['modules'][0]['uuid']),'Pack and module UUID must differ')
for atlas in ['terrain_texture','item_texture']:
    data=json.loads((PACK/'textures'/f'{atlas}.json').read_text())
    for key,value in data['texture_data'].items():
        path=PACK/(value['textures']+'.png')
        check(path.is_file(),f'Missing texture {key}')
        raw=path.read_bytes()
        check(raw[:8]==b'\x89PNG\r\n\x1a\n',f'Invalid PNG {path}')
        dims=struct.unpack('>II',raw[16:24])
        check(dims==(16,16) or (key.endswith('_flow') and dims==(16,128)),f'Unexpected dimensions {path}')
models={}
for path in (PACK/'models').rglob('*.json'):
    for geometry in json.loads(path.read_text())['minecraft:geometry']:
        key=geometry['description']['identifier']
        check(key not in models,f'Duplicate geometry: {key}')
        models[key]=geometry
for n in range(16):
    key=f'geometry.showcase.rotor_{n}'
    check(key in models,f'Missing rotation {n}')
    check(models[key]['bones'][1]['rotation'][1]==-22.5*n,f'Wrong rotation {n}')
cable={b['name'] for b in models['geometry.showcase.cable']['bones']}
check({'north','south','west','east'}<=cable,'Missing connection bones')
check((PACK/'sounds/showcase/chime.ogg').read_bytes()[:4]==b'OggS','Missing Ogg audio')
print(f'PASS: resource pack JSON, atlases, PNGs, {len(models)} geometries, 16 rotations, connection bones, Ogg and UUIDs.')

# Compare rendered, explicit stair cubes against the PHP collision shapes.
for shape,expected in json.loads((BASE/'stair-shapes.json').read_text()).items():
    key='geometry.showcase.stairs_'+shape
    check(key in models, f'Missing stair geometry {shape}')
    actual=[]
    for bone in models[key]['bones']:
        for cube in bone['cubes']:
            x,y,z=cube['origin'];w,h,d=cube['size']
            actual.append([(8-x-w)/16,y/16,(z+8)/16,(8-x)/16,(y+h)/16,(z+d+8)/16])
    check(sorted(actual)==sorted(expected),f'Stair collision/model mismatch: {shape}')
references=json.loads((BASE/'asset-references.json').read_text())
for key in references['geometry']:
    check(key.startswith('minecraft:') or key in models,f'Missing referenced geometry {key}')
for group,atlas in [('block_textures','terrain_texture'),('item_textures','item_texture')]:
    keys=json.loads((PACK/'textures'/f'{atlas}.json').read_text())['texture_data']
    for key in references[group]:check(key in keys,f'Missing referenced texture {key}')
print('PASS: all 10 stair models match server collision; every exported geometry/material/icon reference resolves.')

# Validate attachable -> controller/animation -> bone/texture/geometry relationships.
animations={};controllers={};renderers={}
for path in (PACK/'animations').glob('*.json'):animations.update(json.loads(path.read_text()).get('animations',{}))
for path in (PACK/'animation_controllers').glob('*.json'):controllers.update(json.loads(path.read_text()).get('animation_controllers',{}))
for path in (PACK/'render_controllers').glob('*.json'):renderers.update(json.loads(path.read_text()).get('render_controllers',{}))
known_items=set(json.loads((PACK/'textures/item_texture.json').read_text())['texture_data'])
for path in (PACK/'attachables').glob('*.json'):
    desc=json.loads(path.read_text())['minecraft:attachable']['description']
    item=desc['identifier'].split(':',1)[1]
    check('showcase_'+item in known_items,f'Unknown attachable item {item}')
    geometry=models[desc['geometry']['default']]
    bones={b['name'] for b in geometry['bones']}
    check(len(bones)==len(geometry['bones']),f'Duplicate bone in {item}')
    for bone in geometry['bones']:check('parent' not in bone or bone['parent'] in bones,f'Missing parent in {item}')
    for key,texture in desc['textures'].items():
        if not texture.startswith('textures/misc/'):check((PACK/(texture+'.png')).is_file(),f'Missing gear texture {texture}')
    for renderer in desc['render_controllers']:check(renderer in renderers,f'Missing renderer {renderer}')
    aliases=desc.get('animations',{})
    for alias,reference in aliases.items():
        if reference.startswith('controller.animation.'):
            check(reference in controllers,f'Missing controller {reference}')
            for state in controllers[reference]['states'].values():
                for entry in state.get('animations',[]):
                    for name in ([entry] if isinstance(entry,str) else entry):check(name in aliases,f'Unknown controller animation alias {name}')
        else:
            check(reference in animations,f'Missing animation {reference}')
            check(set(animations[reference].get('bones',{})) <= bones,f'Animation targets missing bones: {reference}')
    for entry in desc.get('scripts',{}).get('animate',[]):
        for alias in ([entry] if isinstance(entry,str) else entry):check(alias in aliases,f'Unknown script alias {alias}')
flipbooks=json.loads((PACK/'textures/flipbook_textures.json').read_text())
check(any(f['atlas_tile']=='showcase_reactor_flow' and f['ticks_per_frame']>0 for f in flipbooks),'Missing reactor flipbook')
print(f'PASS: {len(animations)} animations, {len(controllers)} animation controllers, all gear rigs/bones/poses and reactor flipbook.')

# Every custom animated material must have a matching, complete eight-frame strip.
expected={d['active_texture'] for d in json.loads((BASE/'resources/expansion_blocks.json').read_text()).values() if 'active_texture' in d}
expected.update(seg['active_texture'] for d in json.loads((BASE/'resources/expansion_blocks.json').read_text()).values() for seg in d['segments'] if 'active_texture' in seg)
check(expected <= {f['atlas_tile'] for f in flipbooks},'Missing state-driven flipbooks')
for f in flipbooks:
    raw=(PACK/(f['flipbook_texture']+'.png')).read_bytes()
    check(struct.unpack('>II',raw[16:24])==(16,128),'Flipbook must have eight square frames')
print(f'PASS: {len(flipbooks)} animated state-driven block textures.')

# Texture glitch guards. Each failure here is visible in game:
# - a face whose UV size differs from the face size stretches or squashes texels (mixed pixel sizes);
# - a UV outside its texture samples neighbouring textures in the terrain atlas (bleeding);
# - coplanar faces facing the same way z-fight (flicker as the camera moves);
# - geometry texture_width/height different from the bound PNG scales every UV.
FACE_DIMS={'north':(0,1),'south':(0,1),'east':(2,1),'west':(2,1),'up':(0,2),'down':(0,2)}
FACE_AXES={'north':(2,-1),'south':(2,1),'west':(0,-1),'east':(0,1),'down':(1,-1),'up':(1,1)}
def bounds(c):
    o,s=c['origin'],c['size'];return [min(o[i],o[i]+s[i]) for i in range(3)],[max(o[i],o[i]+s[i]) for i in range(3)]
def coplanar_overlaps(name,cubes):
    for i,(t1,lo,hi,c1) in enumerate(cubes):
        for t2,lo2,hi2,c2 in cubes[i+1:]:
            if t1!=t2:continue
            for face,(axis,sign) in FACE_AXES.items():
                if face not in c1['uv'] or face not in c2['uv']:continue
                if (hi[axis] if sign>0 else lo[axis])!=(hi2[axis] if sign>0 else lo2[axis]):continue
                check(not all(min(hi[k],hi2[k])-max(lo[k],lo2[k])>0 for k in range(3) if k!=axis),f'{name}: coplanar {face} faces z-fight')
faces=0
for path in sorted((PACK/'models/blocks').glob('*.json')):
    geometry=json.loads(path.read_text())['minecraft:geometry'][0]
    desc=geometry['description']
    check((desc['texture_width'],desc['texture_height'])==(16,16),f'{path.name}: block geometry must use 16x16 texture space')
    cubes=[]
    for bone in geometry['bones']:
        transform=(tuple(bone.get('rotation',[0,0,0])),tuple(bone.get('pivot',[0,0,0])))
        for c in bone['cubes']:
            check(isinstance(c.get('uv'),dict),f'{path.name}: block cubes need per-face UVs')
            for face,uv in c['uv'].items():
                faces+=1;a,b=FACE_DIMS[face]
                expected=[min(16,abs(c['size'][a])),min(16,abs(c['size'][b]))]
                check([abs(v) for v in uv['uv_size']]==expected,f'{path.name}: {face} UV {uv["uv_size"]} stretches a {expected} face')
                for start,size in zip(uv['uv'],uv['uv_size']):check(0<=min(start,start+size) and max(start,start+size)<=16,f'{path.name}: {face} UV leaves the texture')
            if not c.get('rotation'):cubes.append((transform,)+tuple(bounds(c))+(c,))
    coplanar_overlaps(path.name,cubes)
gear=0
for path in sorted((PACK/'models/entity').glob('*.json')):
    geometry=json.loads(path.read_text())['minecraft:geometry'][0];desc=geometry['description']
    # In the rest pose, cubes of different bones share a transform unless a bone or cube between them is rotated.
    # Animated bones (legs, arms, spinning gears) also rest at that pose, so their faces must not coincide either.
    by_name={b['name']:b for b in geometry['bones']};cubes=[]
    for bone in geometry['bones']:
        chain=[];at=bone
        while at:
            if any(at.get('rotation',[0,0,0])):chain.insert(0,(tuple(at['rotation']),tuple(at.get('pivot',[0,0,0]))))
            at=by_name.get(at.get('parent'))
        for c in bone['cubes']:
            key=tuple(chain)+(((tuple(c['rotation']),tuple(c.get('pivot',[0,0,0]))),) if any(c.get('rotation',[0,0,0])) else ())
            cubes.append((key,)+tuple(bounds(c))+(c,))
            for face,uv in c['uv'].items():
                gear+=1;a,b=FACE_DIMS[face]
                check(uv['uv_size']==[min(16,max(1,abs(c['size'][a]))),min(16,max(1,abs(c['size'][b])))],f'{path.name}: {face} gear UV must match the face size')
                check(uv['uv'][0]+uv['uv_size'][0]<=desc['texture_width'] and uv['uv'][1]+uv['uv_size'][1]<=desc['texture_height'],f'{path.name}: gear UV leaves the texture')
    coplanar_overlaps(path.name,cubes)
for path in (PACK/'attachables').glob('*.json'):
    desc=json.loads(path.read_text())['minecraft:attachable']['description']
    geometry=models[desc['geometry']['default']]['description']
    raw=(PACK/(desc['textures']['default']+'.png')).read_bytes()
    check(struct.unpack('>II',raw[16:24])==(geometry['texture_width'],geometry['texture_height']),f'{path.name}: geometry texture size must match the bound PNG')
print(f'PASS: {faces} block faces and {gear} gear faces keep one texel per pixel inside their texture; no coplanar overlaps.')
