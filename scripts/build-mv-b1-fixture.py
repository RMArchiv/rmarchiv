#!/usr/bin/env python3
"""Build a tiny original RPG Maker MV game, never from a game/RTP archive.

Only the disposable CI runner may download and assemble the pinned sources.
No package install/build scripts, arbitrary tar extraction or external runtime
network. The browser receives a ZIP of exact source-derived code and own assets.
"""
import hashlib
import io
import json
import os
from pathlib import Path
import re
import struct
import tarfile
import urllib.request
import zipfile
import zlib

assert os.environ.get("GITHUB_ACTIONS") == "true"
assert os.environ.get("RMARCHIV_TEST_ISOLATED") == "1"
root = Path(os.environ["RUNNER_TEMP"]).resolve()
out = root / "rm-mv-b1.zip"
assert root.is_dir() and not out.exists()
lock = json.loads(Path(__file__).with_name("mv-b1-sources.json").read_text())
files = {}
archives = {}


def digest(data):
    return hashlib.sha256(data).hexdigest()


def fetch(entry):
    url = entry["url"]
    assert url.startswith(("https://codeload.github.com/rpgtkoolmv/corescript/tar.gz/",
                           "https://registry.npmjs.org/"))
    with urllib.request.urlopen(url, timeout=60) as response:
        assert response.geturl().startswith(("https://registry.npmjs.org/", "https://codeload.github.com/"))
        data = response.read(32 * 1024 * 1024 + 1)
    assert len(data) <= 32 * 1024 * 1024 and digest(data) == entry["sha256"], "Pinned archive mismatch"
    return tarfile.open(fileobj=io.BytesIO(data), mode="r:gz")


def member(archive, name):
    rows = [r for r in archive.getmembers() if r.name == name]
    assert len(rows) == 1 and rows[0].isfile() and rows[0].size <= 8 * 1024 * 1024, name
    with archive.extractfile(rows[0]) as stream:
        data = stream.read()
    assert len(data) == rows[0].size
    return data


def add(name, data):
    assert name not in files and not name.startswith("/") and ".." not in name.split("/")
    files[name] = data.encode() if isinstance(data, str) else data


core = fetch(lock["core"])
prefix = "corescript-" + lock["core"]["revision"] + "/"
core_license = member(core, prefix + "LICENSE")
assert b"MIT License" in core_license and b"KADOKAWA" in core_license
add("licenses/corescript-MIT.txt", core_license)
mit_terms = core_license[core_license.index(b"Permission is hereby granted"):]
for package in lock["packages"]:
    name = package["name"]
    assert name not in archives
    arc = fetch(package)
    archives[name] = arc
    metadata = json.loads(member(arc, "package/package.json"))
    assert metadata["name"] == name and metadata["version"] == package["version"]
    for notice in package["notices"]:
        add("licenses/" + name + "/" + notice, member(arc, "package/" + notice))
    if "attribution" in package:
        add("licenses/" + name + "/ATTRIBUTION.txt",
            package["attribution"] + "\nLicense: " + package["license"] + "\n")
        if package["license"] == "MIT":
            add("licenses/" + name + "/MIT-permission.txt", mit_terms)
    if "member" in package:
        add("js/libs/" + package["file"], member(arc, "package/" + package["member"]))

# Verify every third-party source listed in Pixi's shipped source map against
# the pinned corresponding release, not just package-name/license metadata.
pixi_map = json.loads(member(archives["pixi.js"], "package/dist/pixi.js.map"))
verified = set()
for source, content in zip(pixi_map["sources"], pixi_map["sourcesContent"], strict=True):
    if source.startswith("node_modules/"):
        _, name, relative = source.split("/", 2)
        upstream = member(archives[name], "package/" + relative).decode()
        assert upstream.replace("\r\n", "\n").strip() == content.replace("\r\n", "\n").strip(), name
        verified.add(name)
expected = {p["name"] for p in lock["packages"] if "member" not in p} - {"intervalometer", "poor-mans-symbol"}
assert verified == expected, "Unexpected Pixi bundled dependency inventory"

modules = json.loads(member(core, prefix + "modules.json"))
assert modules == ["rpg_core", "rpg_managers", "rpg_objects", "rpg_scenes", "rpg_sprites", "rpg_windows"]
for module in modules:
    order = json.loads(member(core, prefix + module + ".json"))
    assert all(n.startswith("js/" + module + "/") and n.endswith(".js") and ".." not in n for n in order)
    add("js/" + module + ".js", b"\n".join(member(core, prefix + n) for n in order))
add("js/main.js", member(core, prefix + "js/main.js"))
add("js/plugins.js", "var $plugins = [];\n")
# The independently licensed upstream versions expose different global names.
# Only namespace aliases; no simulated or overridden engine methods.
add("js/library-names.js", "PIXI.tilemap = pixi_tilemap;\nPIXI.extras.PictureTilingSprite = PIXI.picture.TilingSprite;\nvar makeVideoPlayableInline = enableInlineVideo;\n")
scripts = ["libs/pixi.js", "libs/pixi-tilemap.js", "libs/pixi-picture.js", "libs/fpsmeter.js", "libs/lz-string.js",
           "libs/iphone-inline-video.js", "library-names.js"] + [m + ".js" for m in modules] + ["plugins.js", "main.js"]
add("index.html", '<!doctype html><html><head><meta charset="utf-8"><title>RMArchiv B1</title>'
    '<style>body{background:#101820;margin:0} @font-face{font-family:GameFont;src:local("Liberation Sans")}</style>'
    '</head><body>' + ''.join('<script src="js/' + n + '"></script>' for n in scripts) + '</body></html>')


def data(name, value):
    add("data/" + name + ".json", json.dumps(value, separators=(",", ":"), ensure_ascii=True))


silent = dict(name="", volume=0, pitch=100, pan=0)
vehicle = dict(startMapId=0, startX=0, startY=0, characterName="", characterIndex=0, bgm=silent)
commands = ["Fight", "Escape", "Attack", "Guard", "Item", "Skill", "Equip", "Status",
            "Formation", "Save", "Game End", "Options", "Weapon", "Armor", "Key Item", "Equip",
            "Optimize", "Clear", "New Game", "Continue", "", "To Title", "Cancel", "", "Buy", "Sell"]
data("System", dict(gameTitle="RMArchiv B1 - Green Room", locale="en_US", versionId=1,
    partyMembers=[1], startMapId=1, startX=3, startY=3, title1Name="B1Title", title2Name="",
    optDrawTitle=True, optTransparent=False, optFollowers=False, optSideView=False,
    optDisplayTp=False, optExtraExp=False, optFloorDeath=False, optSlipDeath=False,
    optAutosave=False, hasEncryptedImages=False, hasEncryptedAudio=False,
    encryptionKey="", windowTone=[0,0,0,0], currencyUnit="G", menuCommands=[False,False,False,False,False,True],
    boat=vehicle, ship=vehicle, airship=vehicle, titleBgm=silent, battleBgm=silent, victoryMe=silent,
    defeatMe=silent, gameoverMe=silent, sounds=[silent]*24, switches=["","B1"], variables=["","B1"],
    equipTypes=["","Weapon","Shield","Head","Body","Accessory"], weaponTypes=["","Tool"], armorTypes=["","Cloth"],
    skillTypes=["","Skill"], elements=["","Neutral"], attackMotions=[{"type":0,"weaponImageId":0}]*2,
    magicSkills=[], testBattlers=[], testTroopId=0, terms=dict(
        basic=["Level","Lv","HP","HP","MP","MP","TP","TP","EXP","EXP"], params=["HP","MP","ATK","DEF","MAT","MDF","AGI","LUK"],
        commands=commands, messages=dict(saveMessage="Save your progress.", loadMessage="Load your progress.",
          file="File", alwaysDash="Always Dash", commandRemember="Remember Command", bgmVolume="Music",
          bgsVolume="Ambient", meVolume="Music Effects", seVolume="Sound Effects"))))
data("Actors", [None, dict(id=1, name="B1 Wanderer", nickname="", profile="Original fixture actor",
    classId=1, initialLevel=1, maxLevel=99, characterName="$B1Hero", characterIndex=0,
    faceName="B1Face", faceIndex=0, battlerName="", equips=[0,0,0,0,0], traits=[], note="")])
data("Classes", [None, dict(id=1, name="Explorer", expParams=[30,20,30,30],
    params=[[0]+[v]*99 for v in [100,20,10,10,10,10,10,10]], learnings=[], traits=[], note="")])
for name in ["Skills","Items","Weapons","Armors","Enemies","Troops","States","Animations","CommonEvents"]:
    data(name,[None])
flags=[0]*8192
flags[0]=16
data("Tilesets",[None,dict(id=1,name="Original green tiles",mode=0,flags=flags,
    tilesetNames=["","","","","","B1Ground","","",""],note="")])
data("MapInfos",[None,dict(id=1,expanded=False,name="Green Room",order=1,parentId=0,scrollX=0,scrollY=0)])
width,height=20,15
data("Map001",dict(autoplayBgm=False,autoplayBgs=False,battleback1Name="",battleback2Name="",
    bgm=silent,bgs=silent,disableDashing=False,displayName="Green Room",encounterList=[],encounterStep=30,
    height=height,width=width,note="",parallaxLoopX=False,parallaxLoopY=False,parallaxName="",
    parallaxShow=False,parallaxSx=0,parallaxSy=0,scrollType=0,specifyBattleback=False,tilesetId=1,
    data=[1]*(width*height)+[0]*(5*width*height),events=[None]))


def png(w, h, pixel):
    def chunk(tag, value):
        return struct.pack(">I",len(value))+tag+value+struct.pack(">I",zlib.crc32(tag+value)&0xffffffff)
    raw=b"".join(b"\x00"+bytes(c for x in range(w) for c in pixel(x,y)) for y in range(h))
    return b"\x89PNG\r\n\x1a\n"+chunk(b"IHDR",struct.pack(">IIBBBBB",w,h,8,6,0,0,0))+chunk(b"IDAT",zlib.compress(raw,9))+chunk(b"IEND",b"")


def skin(x,y):
    # Original geometric window skin, including the MV text-color swatches.
    if x>=96 and y>=144:
        index=((y-144)//12)*8+(x-96)//12
        return (240,245,250,255) if index==0 else (110+(index*19)%120,150+(index*11)%100,190,255)
    if x<96 and y<96:
        return (18,39,55,255)
    return (77,154,177,255) if (x%24 in (0,1,22,23) or y%24 in (0,1,22,23)) else (21,54,75,210)


add("img/system/Window.png",png(192,192,skin))
# SceneManager.initGraphics loads this before database/scene readiness.
# The original engine draws it after 20 loading frames, even in Canvas mode.
add("img/system/Loading.png",png(192,48,lambda x,y:(77,154,177,255) if 8<=y<40 and 8<=x<184 and (x//16)%2==0 else (18,39,55,255)))
for name,w,h in [("IconSet",512,512),("Balloon",384,480),("Shadow1",48,48),("Shadow2",48,48),
                 ("Damage",300,300),("States",768,96),("Weapons1",576,384),("Weapons2",576,384),
                 ("Weapons3",576,384),("ButtonSet",240,96)]:
    add("img/system/"+name+".png",png(w,h,lambda x,y:(0,0,0,0)))
add("img/titles1/B1Title.png",png(816,624,lambda x,y:(20+(x//48)%2*8,46+(y//48)%2*12,56,255)))
add("img/tilesets/B1Ground.png",png(768,768,lambda x,y:(38+(x%48==0)*10,100+(y%48==0)*15,72,255)))
add("img/characters/$B1Hero.png",png(144,192,lambda x,y:(246,182,77,255) if 9<=x%48<39 and 8<=y%48<43 else (0,0,0,0)))
add("img/faces/B1Face.png",png(576,288,lambda x,y:(246,182,77,255) if 28<=x%144<116 and 25<=y%144<119 else (19,45,63,255)))
add("licenses/ORIGINAL-ASSETS.txt","RMArchiv B1 original fixture data, geometric PNGs, HTML and namespace aliases: CC0-1.0, dedicated for unrestricted redistribution. No RTP, game archive, fonts, music or third-party plugins included. https://creativecommons.org/publicdomain/zero/1.0/\n")
# Derive the boot inventory from the actual pinned engine, not from assumptions
# about RTP. Add every non-empty image name referenced by this fixture.
boot_source = member(core, prefix + "js/rpg_scenes/Scene_Boot.js").decode()
scene_source = member(core, prefix + "js/rpg_managers/SceneManager.js").decode()
data_source = member(core, prefix + "js/rpg_managers/DataManager.js").decode()
db_block = data_source.split("DataManager._databaseFiles = [", 1)[1].split("];", 1)[0]
required = {"data/" + name for name in re.findall(r"src:\s*'([^']+\.json)'", db_block)}
assert len(required) == 14, "Unexpected CoreScript database inventory"
required.update("img/system/" + name + ".png" for name in re.findall(r"ImageManager\.reserveSystem\('([^']+)'\)", boot_source))
required.update(re.findall(r"Graphics\.setLoadingImage\('([^']+)'\)", scene_source))
system = json.loads(files["data/System.json"])
required.add("data/Map%03d.json" % system["startMapId"])
for key, folder in (("title1Name", "titles1"), ("title2Name", "titles2")):
    if system[key]:
        required.add("img/" + folder + "/" + system[key] + ".png")
for actor in json.loads(files["data/Actors.json"])[1:]:
    for key, folder in (("characterName", "characters"), ("faceName", "faces"), ("battlerName", "sv_actors")):
        if actor[key]:
            required.add("img/" + folder + "/" + actor[key] + ".png")
for tileset in json.loads(files["data/Tilesets.json"])[1:]:
    required.update("img/tilesets/" + name + ".png" for name in tileset["tilesetNames"] if name)
assert required <= files.keys(), "Missing required original MV fixture member"
def verify_silence(value):
    if isinstance(value, dict):
        if {"name", "volume", "pitch", "pan"} <= value.keys():
            assert value["name"] == "", "Unexpected audio dependency"
        for child in value.values():
            verify_silence(child)
    elif isinstance(value, list):
        for child in value:
            verify_silence(child)
for name in required:
    if name.startswith("data/"):
        verify_silence(json.loads(files[name]))
assert b'src:local("Liberation Sans")' in files["index.html"] and b"url(" not in files["index.html"]
assert not any(name.startswith(("audio/", "fonts/")) for name in files)
assert not system["hasEncryptedImages"] and not system["hasEncryptedAudio"]
assert files["js/plugins.js"] == b"var $plugins = [];\n"
print("B1 required database and original image inventory verified:", len(required), "members; no audio/font network dependencies")
add("licenses/SOURCES.json",json.dumps(lock,indent=2)+"\n")
add("licenses/FILE-SHA256.json",json.dumps({name:digest(content) for name,content in sorted(files.items())},indent=2)+"\n")
with zipfile.ZipFile(out,"x",compression=zipfile.ZIP_DEFLATED) as z:
    for name,content in sorted(files.items()):
        info=zipfile.ZipInfo("www/"+name,date_time=(2026,1,1,0,0,0))
        info.create_system=3
        info.external_attr=0o100644<<16
        info.compress_type=zipfile.ZIP_DEFLATED
        z.writestr(info,content)
print("B1 verified sources and original game assembled:",len(files),"files, archive SHA-256",digest(out.read_bytes()))
