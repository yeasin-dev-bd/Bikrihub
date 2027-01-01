<?php
namespace App\Support;
use Illuminate\Support\Str;
class Seo
{
 public static function clean(?string $s,int $len=160): string
 { $s=trim(preg_replace('/\s+/u',' ',strip_tags(html_entity_decode((string)$s,ENT_QUOTES,'UTF-8')))); return Str::limit($s,$len,''); }
 public static function taka($v): string { return '৳'.number_format((float)$v/100,0); }
 public static function productTitle($p): string
 { if(!empty($p->seo_title)) return self::clean($p->seo_title,70);
   $t=self::clean($p->name,70); return mb_strlen($t)<=42 ? $t.' Price in Bangladesh' : $t; }
 public static function productDescription($p): string
 { if(!empty($p->seo_description)) return self::clean($p->seo_description,160);
   $cat=''; try{ $c=$p->categories->first(); $cat=$c?($c->parent? str_replace(["Men's Outfits","Women's Outfits"],['Men','Women'],$c->parent->name).' ':'').$c->name:''; }catch(\Throwable $e){}
   $s=self::clean($p->name,65).' মাত্র '.self::taka($p->price).' টাকায়। সারাদেশে Cash on Delivery (COD) — ছবি ও সাইজ দেখে Bikri Hub থেকে অর্ডার করুন।';
   return self::clean($s,160); }
 public static function categoryLabel($c): string { return trim(($c->parent? str_replace(["Men's Outfits","Women's Outfits"],['Men','Women'],$c->parent->name).' ':'').$c->name); }
 public static function categoryTitle($c): string
 { if(!empty($c->seo_title)) return self::clean($c->seo_title,70); return self::categoryLabel($c).' Price in Bangladesh'; }
 public static function categoryDescription($c): string
 { if(!empty($c->seo_description)) return self::clean($c->seo_description,160);
   $d=self::clean($c->description??'',160); if(mb_strlen($d)>=90) return $d;
   $l=self::categoryLabel($c); return self::clean($l.' collection at Bikri Hub — পছন্দের ডিজাইন বেছে নিন, সারাদেশে Cash on Delivery (COD)। ছবি, সাইজ ও দাম দেখে সহজে অর্ডার করুন।',160); }
 public static function pageDescription($p): string
 { if(!empty($p->seo_description)) return self::clean($p->seo_description,160);
   $body=''; try{$body=$p->renderedBody();}catch(\Throwable $e){$body=$p->body??'';}
   $d=self::clean($body,160); if(mb_strlen($d)>=60) return $d;
   return self::clean(($p->title??'Bikri Hub').' — Bikri Hub, Bangladesh. সারাদেশে Cash on Delivery (COD) সুবিধায় সহজে অর্ডার করুন, বিস্তারিত জানতে পেজটি পড়ুন।',160); }
}
