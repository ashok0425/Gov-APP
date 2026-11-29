/*
 * Name matching in Nepali or Roman letters ("chamal" finds चामल), ranked:
 * exact, transliterated, word, prefix, contains, then near misses. From the
 * Nepal Connect design; shared by the POS, Sales and Purchases pages.
 */
window.NCSearch = (() => {
    'use strict';
    const consonants={'क':'k','ख':'kh','ग':'g','घ':'gh','ङ':'ng','च':'ch','छ':'chh','ज':'j','झ':'jh','ञ':'ny','ट':'t','ठ':'th','ड':'d','ढ':'dh','ण':'n','त':'t','थ':'th','द':'d','ध':'dh','न':'n','प':'p','फ':'ph','ब':'b','भ':'bh','म':'m','य':'y','र':'r','ल':'l','व':'v','श':'sh','ष':'sh','स':'s','ह':'h'};
    const matras={'ा':'a','ि':'i','ी':'i','ु':'u','ू':'u','ृ':'ri','ॄ':'ri','े':'e','ै':'ai','ो':'o','ौ':'au','ॅ':'e','ॉ':'o'};
    const vowels={'अ':'a','आ':'a','इ':'i','ई':'i','उ':'u','ऊ':'u','ऋ':'ri','ए':'e','ऐ':'ai','ओ':'o','औ':'au','ं':'n','ँ':'n','ः':'h','़':''};
    function text(value){if(Array.isArray(value))return value.map(text).join(' ');if(value===null||value===undefined||typeof value==='object')return '';return String(value);}
    function normalize(value){return text(value).normalize('NFKC').toLocaleLowerCase().replace(/[०-९]/g,c=>String(c.charCodeAt(0)-2406)).replace(/[​-‏﻿]/g,'').replace(/[^\p{L}\p{M}\p{N}]+/gu,' ').trim().replace(/\s+/g,' ');}
    function roman(value){return normalize(value).split(' ').map(word=>{let out='',implicit=false;const chars=Array.from(word);for(let i=0;i<chars.length;i++){const c=chars[i];implicit=false;if(consonants[c]){out+=consonants[c];if(chars[i+1]==='्')i++;else if(Object.hasOwn(matras,chars[i+1]))out+=matras[chars[++i]];else{out+='a';implicit=true;}}else out+=Object.hasOwn(vowels,c)?vowels[c]:Object.hasOwn(matras,c)?matras[c]:c;}if(implicit&&chars.length>1)out=out.slice(0,-1);return out.replace(/aa/g,'a').replace(/ee/g,'i').replace(/oo/g,'u').replace(/w/g,'v');}).join(' ');}
    function loose(word){return word.replace(/gy/g,'jny').replace(/sh/g,'s').replace(/chh/g,'ch').replace(/ph/g,'f').replace(/([kgjtdb])h/g,'$1').replace(/[aeiou]/g,'');}
    const cache=new Map();function forms(value){const raw=normalize(value);if(cache.has(raw))return cache.get(raw);const translit=roman(raw),result={raw,translit,words:translit.split(' ').filter(Boolean)};if(cache.size>=1500)cache.clear();cache.set(raw,result);return result;}
    function distance(a,b,limit){if(Math.abs(a.length-b.length)>limit)return limit+1;let prev=Array.from({length:b.length+1},(_,i)=>i),older;for(let i=1;i<=a.length;i++){const row=[i];let min=i;for(let j=1;j<=b.length;j++){row[j]=Math.min(row[j-1]+1,prev[j]+1,prev[j-1]+(a[i-1]===b[j-1]?0:1));if(older&&i>1&&j>1&&a[i-1]===b[j-2]&&a[i-2]===b[j-1])row[j]=Math.min(row[j],older[j-2]+1);min=Math.min(min,row[j]);}if(min>limit)return limit+1;older=prev;prev=row;}return prev[b.length];}
    function tokenRank(candidate,term){const q=forms(term);if(candidate.raw===q.raw)return 0;if(candidate.translit===q.translit)return 1;if(candidate.raw.split(' ').includes(q.raw))return 1;if(candidate.words.includes(q.translit))return 2;if(candidate.raw.startsWith(q.raw))return 3;if(candidate.words.some(w=>w.startsWith(q.translit)))return 3;if(candidate.raw.includes(q.raw))return 4;if(candidate.translit.includes(q.translit))return 5;if(/[0-9]/.test(q.raw))return Infinity;const skeleton=loose(q.translit);if(q.translit.length>=3&&skeleton.length>=2&&candidate.words.some(w=>{const s=loose(w);return s===skeleton||s.startsWith(skeleton)||(q.translit.length>=6&&skeleton.length>=4&&s.length===skeleton.length&&distance(s,skeleton,1)<=1)}))return 6;const limit=q.translit.length>=8?2:1;if(q.translit.length>=4&&candidate.words.some(w=>w.length<80&&distance(w,q.translit,limit)<=limit))return 7;return Infinity;}
    function rank(value,query){const q=normalize(query);if(!q)return 0;const c=forms(value),r=tokenRank(c,q);if(r<2)return r;let worst=0;for(const term of q.split(' ')){const score=tokenRank(c,term);if(!Number.isFinite(score))return Infinity;worst=Math.max(worst,score);}return Math.min(r,worst);}
    function match(value,query){return Number.isFinite(rank(value,query));}
    return Object.freeze({normalize,roman,rank,match});
})();
