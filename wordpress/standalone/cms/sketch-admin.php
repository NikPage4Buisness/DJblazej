<?php
/**
 * Panel szkicu strony (sekcja „Szkic strony” w /admin/podstrony; dane i wyświetlanie: cms/sketch.php).
 *
 * Klient zaznacza myszką na kratce obszary na tekst i na zdjęcia, przesuwa je i zmienia ich rozmiar (uchwyty w rogach, strzałki
 * na klawiaturze), a potem wypełnia je: wpisuje tekst (czcionki strony, pięć rozmiarów) albo wstawia zdjęcie (ALT, trzy rodzaje
 * ramki, dopasowanie i kadr). Bez JavaScriptu każdy obszar ma pola z liczbami (kolumna, wiersz, szerokość, wysokość)
 * i przyciski „Dodaj obszar” zapisujące formularz, więc panel działa też bez skryptu.
 *
 * Pola formularza: blocks[i][cells][j][k|c|r|w|h|body|fs|id|alt|fr|fit|ox|oy|lib|clear|del], zdjęcie z komputera: sk_file_i_j.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Zdjęcie obszaru jako adres miniatury do podglądu w panelu (albo pusty tekst). */
function bb_sk_admin_src( $id ) {
	$src = $id ? wp_get_attachment_image_src( $id, 'medium' ) : false;
	return $src ? (string) $src[0] : '';
}

/** Pola jednego obszaru. $j to numer w formularzu (tekst „__J__” w szablonie dla obszarów dodawanych skryptem). */
function bb_sk_admin_cell( $i, $j, $c, $lib, $new = false ) {
	$f    = 'blocks[' . $i . '][cells][' . $j . ']';
	$uid  = 'sk-' . $i . '-' . $j;
	$text = 'text' === $c['k'];
	$out  = '<fieldset class="sk-cell sk-cell--' . $c['k'] . '" data-j="' . bb_h( $j ) . '" data-k="' . $c['k'] . '"' . ( $new ? ' data-new="1"' : '' )
		. ( ! $text ? ' data-src="' . bb_h( bb_sk_admin_src( (int) $c['id'] ) ) . '"' : '' ) . '>'
		. '<legend>' . ( $text ? 'Obszar tekstu' : 'Obszar zdjęcia' ) . '</legend>'
		. '<input type="hidden" name="' . $f . '[k]" value="' . $c['k'] . '">';
	if ( $text ) {
		$sizes = '';
		foreach ( bb_sk_sizes() as $k => $label ) {
			$sizes .= '<option value="' . $k . '"' . ( $k === $c['fs'] ? ' selected' : '' ) . '>' . bb_h( $label ) . '</option>';
		}
		$out .= '<label for="' . $uid . '-body">Tekst</label>'
			. '<textarea class="sk-body" id="' . $uid . '-body" name="' . $f . '[body]" rows="7">' . bb_h( $c['body'] ) . '</textarea>'
			. '<label for="' . $uid . '-fs">Rozmiar czcionki</label><select class="sk-fs" id="' . $uid . '-fs" name="' . $f . '[fs]">' . $sizes . '</select>'
			. '<p class="hint">Czcionki są takie jak na całej stronie: tekst w kroju do czytania, „Nagłówek” i „Duży nagłówek” w kroju nagłówków. Formatowanie (pogrubienie, listy, linki) opisuje ściąga „Jak formatować tekst” niżej.</p>';
	} else {
		$frames = '';
		foreach ( bb_sk_frames() as $k => $label ) {
			$frames .= '<option value="' . $k . '"' . ( $k === $c['fr'] ? ' selected' : '' ) . '>' . bb_h( $label ) . '</option>';
		}
		$out .= '<div class="sk-thumb">' . ( (int) $c['id'] ? bb_cp_admin_thumb( (int) $c['id'] ) : '<p class="hint">Okno jest puste: wgraj zdjęcie albo wybierz wgrane wcześniej.</p>' ) . '</div>'
			. '<input type="hidden" name="' . $f . '[id]" value="' . (int) $c['id'] . '">'
			. '<label for="' . $uid . '-file">Zdjęcie z komputera</label>'
			. '<input type="file" class="sk-file" id="' . $uid . '-file" name="sk_file_' . $i . '_' . $j . '" accept="image/jpeg,image/png,image/webp">'
			. ( '' !== $lib ? '<details class="cp-lib"><summary>albo wybierz zdjęcie wgrane wcześniej na stronę</summary>' . str_replace( '__SKLIB__', $f . '[lib]', $lib ) . '</details>' : '' )
			. ( (int) $c['id'] ? '<label class="check"><input type="checkbox" class="sk-clear" name="' . $f . '[clear]" value="1"> wyjmij zdjęcie z okna</label>' : '' )
			. '<label for="' . $uid . '-alt">Opis zdjęcia (ALT)</label>'
			. '<input type="text" class="sk-alt" id="' . $uid . '-alt" name="' . $f . '[alt]" maxlength="200" value="' . bb_h( $c['alt'] ) . '" placeholder="np. Pierwszy taniec Młodej Pary">'
			. '<label for="' . $uid . '-fr">Obramowanie</label><select class="sk-fr" id="' . $uid . '-fr" name="' . $f . '[fr]">' . $frames . '</select>'
			. '<label for="' . $uid . '-fit">Dopasowanie do okna</label><select class="sk-fit" id="' . $uid . '-fit" name="' . $f . '[fit]">'
			. '<option value="cover"' . ( 'cover' === $c['fit'] ? ' selected' : '' ) . '>Wypełnij całe okno</option>'
			. '<option value="contain"' . ( 'contain' === $c['fit'] ? ' selected' : '' ) . '>Pokaż całe zdjęcie</option></select>'
			. '<p class="hint">„Wypełnij” przycina brzegi zdjęcia do okna, „Pokaż całe” zostawia puste tło po bokach.</p>'
			. '<label for="' . $uid . '-ox">Kadr: które miejsce zdjęcia zostaje w oknie, poziomo</label>'
			. '<input type="range" class="sk-ox" id="' . $uid . '-ox" name="' . $f . '[ox]" min="0" max="100" step="1" value="' . (int) $c['ox'] . '">'
			. '<label for="' . $uid . '-oy">Kadr: które miejsce zdjęcia zostaje w oknie, pionowo</label>'
			. '<input type="range" class="sk-oy" id="' . $uid . '-oy" name="' . $f . '[oy]" min="0" max="100" step="1" value="' . (int) $c['oy'] . '">'
			. '<p class="hint">Kadr działa, gdy zdjęcie jest większe niż okno. Rozmiar okna zmieniasz na szkicu (uchwyty w rogach) albo liczbami niżej.</p>';
	}
	$num = function ( $key, $label, $min, $max ) use ( $f, $uid, $c ) {
		return '<label for="' . $uid . '-' . $key . '">' . $label . '</label><input type="number" class="sk-num sk-' . $key . '" id="' . $uid . '-' . $key . '" name="' . $f . '[' . $key . ']" min="' . $min . '" max="' . $max . '" step="1" value="' . (int) $c[ $key ] . '">';
	};
	$out .= '<details class="sk-pos"><summary>Położenie i rozmiar (liczby)</summary><div class="sk-pos__grid">'
		. $num( 'c', 'Kolumna od lewej (1 do ' . BB_SK_COLS . ')', 1, BB_SK_COLS )
		. $num( 'r', 'Wiersz od góry', 1, BB_SK_ROWS )
		. $num( 'w', 'Szerokość (w kratkach)', 1, BB_SK_COLS )
		. $num( 'h', 'Wysokość (w kratkach)', 1, 60 )
		. '</div></details>'
		. '<label class="check sk-del-wrap"><input type="checkbox" class="sk-del" name="' . $f . '[del]" value="1"> usuń ten obszar</label>'
		. '<button type="button" class="btn--light btn--small cp-del sk-remove" hidden>Usuń ten obszar</button>'
		. '</fieldset>';
	return $out;
}

/** Cały edytor szkicu jednej sekcji (pod polem nagłówka sekcji). */
function bb_sk_admin_block( $i, $b ) {
	$lib   = bb_cp_admin_library( '__SKLIB__', 'radio', 'Wstaw zdjęcie' );
	$cells = '';
	$next  = 0;
	foreach ( $b['cells'] as $j => $c ) {
		$cells .= bb_sk_admin_cell( $i, $j, $c, $lib );
		$next   = $j + 1;
	}
	$tpl = '';
	foreach ( array( 'text', 'photo' ) as $k ) {
		$d    = bb_sk_cell_norm(
			array(
				'k' => $k,
				'c' => 1,
				'r' => 1,
			)
		);
		$tpl .= '<template data-tpl="' . $k . '">' . bb_sk_admin_cell( $i, '__J__', $d, $lib, true ) . '</template>';
	}
	return '<div class="sk" data-sk data-next="' . (int) $next . '" data-max="' . BB_SK_MAX . '">'
		. '<p class="hint">Szkic strony to kratka, na której zaznaczasz miejsca na tekst i zdjęcia. Każdy obszar możesz przesunąć i powiększyć albo pomniejszyć,'
		. ' a potem wypełnić treścią. Na telefonie obszary ułożą się jeden pod drugim, od góry do dołu.</p>'
		. '<div class="sk__bar sk__jsonly" hidden><strong>Zaznaczam:</strong>'
		. '<label class="check"><input type="radio" name="sktool_' . $i . '" value="text" checked> Obszar tekstu</label>'
		. '<label class="check"><input type="radio" name="sktool_' . $i . '" value="photo"> Obszar zdjęcia</label>'
		. '<span class="muted">Przeciągnij po wolnych kratkach (myszką albo palcem) albo kliknij wolne miejsce, żeby zaznaczyć obszar. Rogi zaznaczonego obszaru zmieniają jego rozmiar.</span></div>'
		. '<div class="sk__wrap"><div class="sk__main"><div class="sk__canvas" aria-label="Szkic strony: kratka z obszarami na tekst i zdjęcia"></div>'
		. '<p class="sk__status muted" role="status" aria-live="polite"></p></div>'
		. '<div class="sk__side"><p class="sk__pick hint sk__jsonly" hidden>Kliknij obszar na szkicu, żeby go wypełnić: wpisać tekst albo wstawić zdjęcie.</p>'
		. '<div class="sk__panels">' . $cells . '</div>'
		. '<div class="sk__nojs"><button type="submit" class="btn--light btn--small" name="op" value="skadd:' . $i . ':text">+ Dodaj obszar tekstu</button>'
		. '<button type="submit" class="btn--light btn--small" name="op" value="skadd:' . $i . ':photo">+ Dodaj obszar zdjęcia</button></div>'
		. '</div></div>' . $tpl . '</div>';
}

/** Zdjęcia, teksty i ustawienia obszarów szkicu z wysłanego formularza (zapis plików: bb_cp_uploads). */
function bb_sk_from_post( $i, $posted, $id, &$errors ) {
	ksort( $posted, SORT_NUMERIC );
	$out = array();
	foreach ( $posted as $j => $c ) {
		if ( ! is_array( $c ) || ! isset( $c['k'] ) || ! in_array( $c['k'], array( 'text', 'photo' ), true ) || ! empty( $c['del'] ) ) {
			continue;
		}
		$row = array(
			'k' => $c['k'],
			'c' => isset( $c['c'] ) ? $c['c'] : 1,
			'r' => isset( $c['r'] ) ? $c['r'] : 1,
			'w' => isset( $c['w'] ) ? $c['w'] : null,
			'h' => isset( $c['h'] ) ? $c['h'] : null,
		);
		if ( 'text' === $c['k'] ) {
			$row['body'] = isset( $c['body'] ) ? $c['body'] : '';
			$row['fs']   = isset( $c['fs'] ) ? $c['fs'] : 'm';
		} else {
			$pid = isset( $c['id'] ) && is_scalar( $c['id'] ) && ctype_digit( (string) $c['id'] ) ? (int) $c['id'] : 0;
			if ( $pid && ! wp_attachment_is_image( $pid ) ) {
				$pid = 0;
			}
			if ( ! empty( $c['clear'] ) ) {
				$pid = 0;
			}
			if ( isset( $c['lib'] ) && is_scalar( $c['lib'] ) && ctype_digit( (string) $c['lib'] ) && wp_attachment_is_image( (int) $c['lib'] ) ) {
				$pid = (int) $c['lib'];
			}
			$up = bb_cp_uploads( 'sk_file_' . (int) $i . '_' . (int) $j, $errors, bb_page_slug( $id ) );
			if ( $up ) {
				$pid = (int) $up[0];
			}
			$row['id']  = $pid;
			$row['alt'] = isset( $c['alt'] ) ? $c['alt'] : '';
			$row['fr']  = isset( $c['fr'] ) ? $c['fr'] : 'none';
			$row['fit'] = isset( $c['fit'] ) ? $c['fit'] : 'cover';
			$row['ox']  = isset( $c['ox'] ) ? $c['ox'] : 50;
			$row['oy']  = isset( $c['oy'] ) ? $c['oy'] : 50;
		}
		$out[] = $row;
	}
	return $out;
}

/** Style panelu szkicu (dołączane do arkusza panelu w cms/admin.php). */
function bb_sk_admin_css() {
	return '.card--wide:has([data-sk]){width:min(1240px,100%)}.sk{container-type:inline-size;margin-top:10px}'
		. '.sk__bar{display:flex;flex-wrap:wrap;align-items:center;gap:6px 18px;margin:10px 0}.sk__bar .check{margin:0}.sk__bar[hidden],.sk__pick[hidden]{display:none}'
		. '.sk__wrap{display:block}.sk__canvas{display:none}.sk__status{min-height:1.4em;margin:6px 0 0}'
		. '.sk--js .sk__canvas{display:block;position:relative;width:100%;height:calc(var(--rows,8)*var(--u,36px));background-color:#fff;border:1px solid #c9c9c9;border-radius:10px;cursor:crosshair;touch-action:pan-y;user-select:none;-webkit-user-select:none;'
		. 'background-image:linear-gradient(to right,rgba(0,0,0,.08) 1px,transparent 1px),linear-gradient(to bottom,rgba(0,0,0,.08) 1px,transparent 1px);background-size:calc(100%/24) var(--u,36px)}'
		. '.sk__rect{position:absolute;left:calc((var(--c) - 1)*100%/24);top:calc((var(--r) - 1)*var(--u));width:calc(var(--w)*100%/24);height:calc(var(--h)*var(--u));display:flex;flex-direction:column;overflow:visible;border:2px solid;border-radius:6px;cursor:move;touch-action:none;font-size:11px;line-height:1.3;outline:0}'
		. '.sk__rect--text{background:rgba(27,111,201,.12);border-color:#1b6fc9;color:#0d4a8a}.sk__rect--photo{background:rgba(224,38,47,.09);border-color:#e0262f;color:#a3121a}'
		. '.sk__rect:focus-visible,.sk__rect.is-sel{box-shadow:0 0 0 3px #111;z-index:2}.sk__rect--round,.sk__rect--round .sk__prev{border-radius:50%}'
		. '.sk__lbl{position:relative;z-index:1;align-self:flex-start;margin:3px;padding:1px 6px;border-radius:5px;background:#fff;font-size:11px;letter-spacing:.04em;text-transform:uppercase;pointer-events:none}'
		. '.sk__prev{position:absolute;inset:0;overflow:hidden;border-radius:4px;pointer-events:none}.sk__prev img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}'
		. '.sk__txt{padding:26px 6px 4px;color:#222;font-family:Georgia,serif;line-height:1.35;overflow:hidden;max-height:100%;word-break:break-word}'
		. '.sk__h{position:absolute;z-index:3;width:14px;height:14px;background:#fff;border:2px solid currentColor;border-radius:3px}'
		. '.sk__h[data-d=nw]{left:-8px;top:-8px;cursor:nwse-resize}.sk__h[data-d=ne]{right:-8px;top:-8px;cursor:nesw-resize}.sk__h[data-d=sw]{left:-8px;bottom:-8px;cursor:nesw-resize}.sk__h[data-d=se]{right:-8px;bottom:-8px;cursor:nwse-resize}'
		. '.sk__ghost{position:absolute;z-index:4;left:calc((var(--c) - 1)*100%/24);top:calc((var(--r) - 1)*var(--u));width:calc(var(--w)*100%/24);height:calc(var(--h)*var(--u));border:2px dashed #111;border-radius:6px;background:rgba(0,0,0,.07);pointer-events:none}.sk__ghost.bad{border-color:#c01820;background:rgba(192,24,32,.14)}'
		. '.sk-cell{margin-top:12px;background:#fff}.sk-cell legend{font-weight:700}.sk-cell .cp-thumb{max-width:260px}.sk-cell input[type=range]{width:100%;padding:0}.sk-cell textarea{width:100%;padding:12px 14px;border:1px solid #bbb;border-radius:10px;font:inherit}'
		. '.sk-cell input[type=number]{width:100%;padding:8px 10px;border:1px solid #bbb;border-radius:8px;font:inherit}.sk-pos{margin-top:12px}.sk-pos summary{cursor:pointer;color:#c01820;font-weight:600}.sk-pos__grid{display:grid;grid-template-columns:1fr 1fr;gap:0 12px}'
		. '.sk-remove{margin-top:14px}.sk-remove[hidden]{display:none}.sk__nojs{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}'
		. '.sk--js .sk-cell{display:none}.sk--js .sk-cell.is-sel{display:block}.sk--js .sk__nojs,.sk--js .sk-del-wrap{display:none}'
		. '@container (min-width:900px){.sk--js .sk__wrap{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:18px;align-items:start}.sk--js .sk__side{position:sticky;top:12px;max-height:calc(100vh - 24px);overflow:auto;padding-right:2px}}'
		. '.cp-ins{position:relative;margin:18px 0 0;text-align:center}.cp-ins summary{list-style:none;cursor:pointer;display:flex;align-items:center;gap:12px;color:#777;font-size:14px;font-weight:600}'
		. '.cp-ins summary::-webkit-details-marker{display:none}.cp-ins summary::before,.cp-ins summary::after{content:"";flex:1;border-top:2px dashed #cfcfcf}'
		. '.cp-ins summary span{padding:5px 14px;border:1px solid #ddd;border-radius:999px;background:#fff}.cp-ins summary:hover span,.cp-ins summary:focus-visible span,.cp-ins[open] summary span{border-color:#e0262f;color:#c01820}'
		. '.cp-ins summary:hover::before,.cp-ins summary:hover::after,.cp-ins[open] summary::before,.cp-ins[open] summary::after{border-top-color:#e0262f}'
		. '.cp-ins__types{display:flex;flex-wrap:wrap;justify-content:center;gap:8px;margin:10px 0 2px}.cp-ins__types button{margin:0}';
}

/** Skrypt edytora szkicu (jeden na formularz; obsługuje każdy blok z atrybutem data-sk). */
function bb_sk_admin_script() {
	return <<<'JS'
(function(){
var COLS=24,ROWS=120,MAXH=60;
function q(s,r){return (r||document).querySelector(s);}
function qa(s,r){return Array.prototype.slice.call((r||document).querySelectorAll(s));}
function clamp(v,a,b){return Math.max(a,Math.min(b,v));}
var SIZES={s:.8,m:1,l:1.25,h:1.7,hh:2.2};
function init(root){
 var canvas=q('.sk__canvas',root),panels=q('.sk__panels',root),status=q('.sk__status',root),pick=q('.sk__pick',root);
 var tpl={text:q('template[data-tpl="text"]',root),photo:q('template[data-tpl="photo"]',root)};
 var next=parseInt(root.getAttribute('data-next'),10)||0,max=parseInt(root.getAttribute('data-max'),10)||60,drag=null;
 root.classList.add('sk--js');
 qa('.sk__jsonly',root).forEach(function(e){e.hidden=false;});
 function say(t){status.textContent=t||'';}
 function tool(){var r=q('.sk__bar input:checked',root);return r?r.value:'text';}
 function panel(j){return q('.sk-cell[data-j="'+j+'"]',panels);}
 function live(){return qa('.sk-cell',panels).filter(function(p){return !p.hasAttribute('data-gone');});}
 function num(p,k){return q('.sk-'+k,p);}
 function geom(p){return {c:+num(p,'c').value||1,r:+num(p,'r').value||1,w:+num(p,'w').value||1,h:+num(p,'h').value||1};}
 function rect(p){return q('.sk__rect[data-j="'+p.getAttribute('data-j')+'"]',canvas);}
 function put(p,g){['c','r','w','h'].forEach(function(k){num(p,k).value=g[k];});var rc=rect(p);if(rc){['c','r','w','h'].forEach(function(k){rc.style.setProperty('--'+k,g[k]);});}}
 function hits(g,skip){return live().some(function(p){if(p===skip){return false;}var o=geom(p);return g.c<o.c+o.w&&g.c+g.w>o.c&&g.r<o.r+o.h&&g.r+g.h>o.r;});}
 function unit(){return canvas.clientWidth/COLS;}
 function layout(){
  canvas.style.setProperty('--u',unit()+'px');
  var m=0;
  live().forEach(function(p,n){var g=geom(p);m=Math.max(m,g.r+g.h-1);var rc=rect(p);if(rc){q('.sk__lbl',rc).textContent=(n+1)+'. '+(p.getAttribute('data-k')==='text'?'Tekst':'Zdjęcie');rc.setAttribute('aria-label',(p.getAttribute('data-k')==='text'?'Obszar tekstu ':'Obszar zdjęcia ')+(n+1)+', kolumna '+g.c+', wiersz '+g.r+', szerokość '+g.w+', wysokość '+g.h+'. Strzałki przesuwają, Shift ze strzałkami zmienia rozmiar.');}});
  canvas.style.setProperty('--rows',clamp(m+3,8,ROWS));
 }
 function prev(p){
  var rc=rect(p);if(!rc){return;}
  var box=q('.sk__prev',rc),k=p.getAttribute('data-k');
  box.innerHTML='';
  if(k==='text'){
   var d=document.createElement('div');d.className='sk__txt';
   d.style.fontSize=(11*(SIZES[q('.sk-fs',p).value]||1))+'px';
   d.textContent=q('.sk-body',p).value.replace(/[#*\[\]]/g,'').slice(0,160);
   box.appendChild(d);
  }else{
   var src=p.getAttribute('data-src')||'';
   if(src){var im=new Image();im.alt='';im.src=src;im.style.objectFit=q('.sk-fit',p).value;im.style.objectPosition=q('.sk-ox',p).value+'% '+q('.sk-oy',p).value+'%';box.appendChild(im);}
   rc.classList.toggle('sk__rect--round',q('.sk-fr',p).value==='round');
  }
 }
 function select(j){
  qa('.sk__rect',canvas).forEach(function(r){r.classList.toggle('is-sel',r.getAttribute('data-j')===j);});
  qa('.sk-cell',panels).forEach(function(p){p.classList.toggle('is-sel',p.getAttribute('data-j')===j);});
  pick.hidden=!!j;
 }
 function mk(p){
  var rc=document.createElement('div'),k=p.getAttribute('data-k');
  rc.className='sk__rect sk__rect--'+k;rc.setAttribute('data-j',p.getAttribute('data-j'));rc.tabIndex=0;rc.setAttribute('role','button');
  rc.innerHTML='<b class="sk__lbl"></b><div class="sk__prev"></div><i class="sk__h" data-d="nw"></i><i class="sk__h" data-d="ne"></i><i class="sk__h" data-d="sw"></i><i class="sk__h" data-d="se"></i>';
  canvas.appendChild(rc);put(p,geom(p));prev(p);return rc;
 }
 function wire(p){
  p.addEventListener('change',function(e){
   var t=e.target;
   if(t.classList.contains('sk-num')){
    var g=geom(p);g.c=clamp(Math.round(g.c),1,COLS);g.r=clamp(Math.round(g.r),1,ROWS);g.w=clamp(Math.round(g.w),1,COLS-g.c+1);g.h=clamp(Math.round(g.h),1,Math.min(MAXH,ROWS-g.r+1));
    if(hits(g,p)){var rc=rect(p);g={c:+rc.style.getPropertyValue('--c'),r:+rc.style.getPropertyValue('--r'),w:+rc.style.getPropertyValue('--w'),h:+rc.style.getPropertyValue('--h')};say('Ten obszar nachodził na inny, więc wrócił na poprzednie miejsce.');}
    put(p,g);layout();return;
   }
   if(t.classList.contains('sk-file')&&t.files&&t.files[0]){
    p.setAttribute('data-src',URL.createObjectURL(t.files[0]));
    qa('input[type=radio]',p).forEach(function(r){r.checked=false;});
   }
   if(t.type==='radio'&&t.checked){
    var im=t.parentNode.querySelector('img');if(im){p.setAttribute('data-src',im.getAttribute('src'));}
    var f=q('.sk-file',p);if(f){f.value='';}
   }
   if(t.classList.contains('sk-clear')&&t.checked){p.setAttribute('data-src','');}
   prev(p);
  });
  p.addEventListener('input',function(e){if(!e.target.classList.contains('sk-num')){prev(p);}});
  var rm=q('.sk-remove',p);
  rm.hidden=false;
  rm.addEventListener('click',function(){
   var rc=rect(p);if(rc){rc.parentNode.removeChild(rc);}
   if(p.hasAttribute('data-new')){p.parentNode.removeChild(p);}else{q('.sk-del',p).checked=true;p.setAttribute('data-gone','1');p.classList.remove('is-sel');}
   select('');layout();say('Obszar usunięty. Zapisz stronę, żeby zmiana została zapamiętana.');
  });
 }
 function add(kind,g){
  var t=tpl[kind];if(!t){return;}
  var j=String(next++),wrap=document.createElement('div');
  wrap.innerHTML=t.innerHTML.replace(/__J__/g,j);
  var p=wrap.firstElementChild;panels.appendChild(p);put(p,g);mk(p);wire(p);layout();select(j);
  say('Dodano obszar. Wypełnij go: wpisz tekst albo wybierz zdjęcie.');
  var rc=rect(p);if(rc){rc.focus({preventScroll:true});}
  if(window.innerWidth<1000&&panels.scrollIntoView){panels.scrollIntoView({block:'nearest',behavior:'smooth'});}
 }
 function pos(e){var b=canvas.getBoundingClientRect(),u=unit();return {x:(e.clientX-b.left)/u,y:(e.clientY-b.top)/u};}
 function ghost(g){
  var gh=drag.gh;['c','r','w','h'].forEach(function(k){gh.style.setProperty('--'+k,g[k]);});
  gh.classList.toggle('bad',hits(g)||g.h>MAXH);
 }
 canvas.addEventListener('pointerdown',function(e){
  if(e.button>0){return;}
  var h=e.target.closest('.sk__h'),rc=e.target.closest('.sk__rect'),pt=pos(e);
  if(rc){
   var p=panel(rc.getAttribute('data-j'));select(rc.getAttribute('data-j'));
   drag={m:h?h.getAttribute('data-d'):'move',p:p,g:geom(p),x:pt.x,y:pt.y,id:e.pointerId};
   rc.focus({preventScroll:true});
  }else{
   var c=clamp(Math.floor(pt.x)+1,1,COLS),r=clamp(Math.floor(pt.y)+1,1,ROWS),gh=document.createElement('div');
   gh.className='sk__ghost';canvas.appendChild(gh);
   drag={m:'draw',a:{c:c,r:r},g:{c:c,r:r,w:1,h:1},gh:gh,moved:false,id:e.pointerId};ghost(drag.g);select('');
  }
  try{canvas.setPointerCapture(e.pointerId);}catch(x){}
  e.preventDefault();
 });
 canvas.addEventListener('pointermove',function(e){
  if(!drag||e.pointerId!==drag.id){return;}
  var pt=pos(e);
  if(drag.m==='draw'){
   var c=clamp(Math.floor(pt.x)+1,1,COLS),r=clamp(Math.floor(pt.y)+1,1,ROWS);
   var g={c:Math.min(drag.a.c,c),r:Math.min(drag.a.r,r),w:Math.abs(drag.a.c-c)+1,h:Math.abs(drag.a.r-r)+1};
   if(g.w>1||g.h>1){drag.moved=true;}
   drag.g=g;ghost(g);return;
  }
  var dx=Math.round(pt.x-drag.x),dy=Math.round(pt.y-drag.y),o=drag.g,g2={c:o.c,r:o.r,w:o.w,h:o.h},m=drag.m;
  if(m==='move'){g2.c=clamp(o.c+dx,1,COLS-o.w+1);g2.r=clamp(o.r+dy,1,ROWS-o.h+1);}
  else{
   if(m.indexOf('e')>-1){g2.w=clamp(o.w+dx,1,COLS-o.c+1);}
   if(m.indexOf('w')>-1){var nc=clamp(o.c+dx,1,o.c+o.w-1);g2.w=o.c+o.w-nc;g2.c=nc;}
   if(m.indexOf('s')>-1){g2.h=clamp(o.h+dy,1,Math.min(MAXH,ROWS-o.r+1));}
   if(m.indexOf('n')>-1){var nr=clamp(o.r+dy,Math.max(1,o.r+o.h-MAXH),o.r+o.h-1);g2.h=o.r+o.h-nr;g2.r=nr;}
  }
  if(!hits(g2,drag.p)){put(drag.p,g2);layout();}
 });
 function finish(e){
  if(!drag||e.pointerId!==drag.id){return;}
  var d=drag;drag=null;
  try{canvas.releasePointerCapture(e.pointerId);}catch(x){}
  if(d.m!=='draw'){layout();prev(d.p);return;}
  if(d.gh.parentNode){d.gh.parentNode.removeChild(d.gh);}
  if(e.type==='pointercancel'){return;}
  var kind=tool(),g=d.g;
  if(live().length>=max){say('Szkic ma już najwięcej obszarów ('+max+'). Usuń któryś, żeby dodać nowy.');return;}
  if(!d.moved){
   var s=kind==='text'?[12,5]:[10,10];
   g={c:g.c,r:g.r,w:s[0],h:s[1]};g.c=clamp(g.c,1,COLS-g.w+1);g.r=clamp(g.r,1,ROWS-g.h+1);
   for(var n=0;n<60&&hits(g)&&(g.w>1||g.h>1);n++){if(g.w>=g.h&&g.w>1){g.w--;}else if(g.h>1){g.h--;}}
  }
  g.h=Math.min(g.h,MAXH);
  if(hits(g)){say('Tu nie ma wolnego miejsca. Zaznacz inny, pusty fragment kratki.');return;}
  add(kind,g);
 }
 canvas.addEventListener('pointerup',finish);
 canvas.addEventListener('pointercancel',finish);
 canvas.addEventListener('focusin',function(e){var rc=e.target.closest&&e.target.closest('.sk__rect');if(rc&&e.target===rc){select(rc.getAttribute('data-j'));}});
 canvas.addEventListener('keydown',function(e){
  var rc=e.target;if(!rc.classList||!rc.classList.contains('sk__rect')){return;}
  var d={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]}[e.key];if(!d){return;}
  e.preventDefault();
  var p=panel(rc.getAttribute('data-j')),o=geom(p),g={c:o.c,r:o.r,w:o.w,h:o.h};
  if(e.shiftKey){g.w=clamp(o.w+d[0],1,COLS-o.c+1);g.h=clamp(o.h+d[1],1,Math.min(MAXH,ROWS-o.r+1));}
  else{g.c=clamp(o.c+d[0],1,COLS-o.w+1);g.r=clamp(o.r+d[1],1,ROWS-o.h+1);}
  if(!hits(g,p)){put(p,g);layout();}
 });
 qa('.sk-cell',panels).forEach(function(p){mk(p);wire(p);});
 layout();select('');
 window.addEventListener('resize',layout);
 if(window.ResizeObserver){var lw=canvas.clientWidth;new ResizeObserver(function(){if(canvas.clientWidth!==lw){lw=canvas.clientWidth;layout();}}).observe(canvas);}
}
qa('[data-sk]').forEach(init);
})();
JS;
}
