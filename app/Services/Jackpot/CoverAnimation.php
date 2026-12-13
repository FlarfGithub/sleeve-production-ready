<?php

namespace App\Services\Jackpot;

/** All offsets use the short side of the output. Keep the Studio monitor in sync. */
final class CoverAnimation
{
    public const VERSION = 'sleeve-motion-v1';

    public static function filters(array $segment, array $design, int $w, int $h): string
    {
        $matte = match ($design['palette']) {
            'ink' => '101f3e', 'mint' => 'a2eed8', 'ice' => 'd8eaff', 'rose' => 'ffc5c3',
        };
        $opacity = $design['palette'] === 'ink' ? .58 : .85;
        $side = min($w, $h);
        $size = ($design['layout'] === 'inset' ? .8 : 1) * $design['zoom'] / 100;
        $width = (int) round($w * $size);
        $height = (int) round($h * $size);
        $fit = $design['layout'] === 'fill' ? 'increase' : 'decrease';
        $panels = ($segment['effect'] ?? '') === 'panels';
        $offset = (int) round($segment['startMs'] * .03);
        $time = "(t+$offset/30)";
        $loop = 'loop=loop=-1:size=1,fps=30,setsar=1';
        // Scale, defocus and tint a single frame before repeating it. Leave room for parallax.
        $bw = (int) round($w / 5);
        $bh = (int) round($h / 5);
        $bg = "scale=$bw:$bh:force_original_aspect_ratio=increase,crop=$bw:$bh,gblur=sigma=12"
            .",scale=".($w + 80).':'.($h + 80).",drawbox=color=0x$matte@$opacity:t=fill,$loop"
            .",crop=$w:$h:'40+36*sin(0.6*$time)':'40+34*cos(0.7*$time)'";
        $art = "scale=$width:$height:force_original_aspect_ratio=$fit,format=yuva444p";
        if ($fit === 'increase') {
            $art .= ",crop=$width:$height";
        }
        $art .= ',drawbox=color=white@0.20:t=2';

        if ($panels) {
            return "split[bg][art];[bg]{$bg}[base];[art]$art,$loop,".self::panels($side);
        }

        // Open B upwards. In the shared section the disc comes out below, then above.
        $reveal = $offset === 0 ? "sin(PI*(0.2+0.8*t/3))" : "-sin(PI*($time-3)/6)";
        $tilt = "0.065*sin(PI*$time/3)";
        $x = "0.06*$side*($tilt)/0.065";
        $y = "0.29*$side*($reveal)";
        $disc = (int) round($side * .78);
        $pad = (int) round($side * .085);
        $shadow = (int) round($side * .016);

        return "split=3[bg][art][disc];[bg]{$bg}[base];"
            .'[disc]'.self::record().",$loop,rotate='PI*0.52*$time':c=none,scale=$disc:{$disc}[vinyl];"
            ."[base][vinyl]overlay=x='(W-w)/2-($x)':y='(H-h)/2-($y)':format=yuv444[back];"
            ."[art]$art,pad=iw+2*$pad:ih+2*$pad:$pad:$pad:color=black@0,split[print][shade];"
            ."[shade]lut=y=16:u=128:v=128:a=val*0.55,gblur=sigma={$shadow}[shadow];"
            ."[shadow][print]overlay=y=-$shadow:format=auto,format=yuva444p,$loop,rotate='$tilt':c=none[sleeve];"
            ."[back][sleeve]overlay=x='(W-w)/2+$x':y='(H-h)/2+$y+$shadow':format=yuv444,format=yuv420p";
    }

    private static function panels(int $side): string
    {
        // Transparent padding gives the six panels identical widths.
        $graph = 'pad=ceil(iw/6)*6:ih:(ow-iw)/2:0:color=black@0,split=6[p0][p1][p2][p3][p4][p5];';
        $back = 'base';
        for ($i = 0; $i < 6; $i++) {
            $next = $i + 1;
            $dy = ($i % 2 ? 1 : -1) * .28 * $side;
            $settle = "(1+cos(PI*clip((t-0.14*$i)/1.25,0,1)))/2";
            $graph .= "[p$i]crop=iw/6:ih:ow*$i:0:exact=1[strip$i];"
                ."[$back][strip$i]overlay=x='(W-w*6)/2+w*$i':y='(H-h)/2+$dy*$settle':format=yuv444";
            $back = "layer$i";
            $graph .= $next === 6 ? ',format=yuv420p' : "[$back];";
        }

        return $graph;
    }

    /** Grooves, specular reflection, a label sampled from the cover and a spindle hole. */
    private static function record(): string
    {
        $radius = 'hypot(X-300,Y-300)';
        $grooves = '32+7*sin(ld(0)*1.7)+5*sin(ld(0)*0.24)+68*pow(cos(atan2(Y-300,X-300)+0.55),16)';
        $luma = "st(0,$radius);if(lt(ld(0),99),lum(X,Y),if(gt(ld(0),296),88,$grooves))";

        return 'scale=204:204:force_original_aspect_ratio=increase,crop=204:204,format=yuva444p,pad=600:600:198:198,'
            ."geq=lum='$luma':cb='if(lt($radius,99),cb(X,Y),132)':cr='if(lt($radius,99),cr(X,Y),127)'"
            .":a='255*between($radius,7,298)'";
    }
}
