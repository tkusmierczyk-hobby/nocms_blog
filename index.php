<!DOCTYPE html>

<html xmlns="http://www.w3.org/1999/xhtml" lang="pl" xml:lang="pl">

<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0"> 
<link rel="stylesheet" type="text/css" href="style.css">
<script src="actions.js"></script>
<?php include 'config.php'; ?>
<title><?php echo(htmlspecialchars($PAGE_TITLE)); ?></title>

<body onload="onLoad()" onresize="onResize()">
<a href="./" class="logoLink" aria-label="Main page"></a>

<?php

###############################################################################

###############################################################################
###############################################################################
###############################################################################
# Execution:

$files = list_dir($ENTRIES_DIR); # retrieve list of files and directories
$entries = parse_entries($files, $ENRICHERS); # parse file names to extract entries


$LABEL2COUNT = extract_label2count($entries); # extract list of used labels (name=>count)
if ($LABEL2COUNT[$EMPTY_LABEL]>0) $LABEL2COUNT[$EMPTY_LABEL] = 1000000; # fix inf popularity for empty label
arsort($LABEL2COUNT); # sort labels by decreasing popularity

$ENABLED_LABELS = explode(",", $_GET["labels"]); # which labels to show
$ENABLED_LABELS = array_intersect($ENABLED_LABELS, array_keys($LABEL2COUNT));

# filter entries by labels 
$MATCH_ALL_LABELS = get($_GET["alllabels"], "0")=="1"; # if not set use 'any' by default
$min_matched_labels = $MATCH_ALL_LABELS? count($ENABLED_LABELS): min(1, count($ENABLED_LABELS));
foreach ($entries as $ix => $entry) {
    $num_matched_labels = count(array_intersect($ENABLED_LABELS, $entry["labels"]));
    if($num_matched_labels<$min_matched_labels) unset($entries[$ix]);    
}

# sort entries
usort($entries, $ORDER_PREDICATE); 

# filter entries by page number
// must stay a positive integer: 0 divides by zero, negative/fractional values
// make $last_page huge and the page-links loop below runs (almost) forever
if (!is_null($_GET["display"])) $PER_PAGE = max(1, (int)$_GET["display"]);
[$page, $start, $end, $last_page]= paging($entries, $PER_PAGE, $_GET["page"]);
[$start, $end] = [count($entries)-$end, count($entries)-$start]; # paging uses reversed order of ixs
$entries = array_slice($entries, $start, $end-$start, true);

###############################################################################
###############################################################################
###############################################################################
# HTML code generation:

# labels' nav panel------------------------
if ($SHOW_LABELS_PANEL) {
    echo("<nav>\n");

    $query = query(["labels"=>implode(',', array_keys($LABEL2COUNT)), "alllabels"=>"0"], ["page", "display"]);
    echo("<a class='label labelNav labelNavEnableAll' href='?$query'></a>\n");
    
    $query = query(["labels"=>""], ["page", "display"]);
    echo("<a class='label labelNav labelNavDisableAll' href='?$query'></a>\n");
    
    $query = query(["alllabels"=>($MATCH_ALL_LABELS? "0": "1")],  ["page", "display"]);
    $cssclass = $MATCH_ALL_LABELS? "All": "Any";
    echo("<a class='label labelNav labelNavMatch$cssclass' href='?$query'></a>\n");
    
    foreach($LABEL2COUNT as $label => $count) echo(label_nav_html($label, $ENABLED_LABELS)."\n");
    
    echo("</nav>\n");    
}
#------------------------------------------

# list of the entries (parsed file names)--
echo("<article>\n");
echo($HEADER."\n");
foreach ($entries as $entry) {
    foreach ($SHOWN_ENRICHERS as $field_name => $enricher) $entry[$field_name] = $enricher($entry);
    echo(format_fields($ENTRY_FORMAT, $entry));
}
echo("</article>\n");
#------------------------------------------

# paging (footer) -------------------------
#echo "page: $page (#$start - #$end) - $last_page<br />\n";
echo("<footer>\n");

# prev page button
$query = query(["page"=>min([$last_page, $page+1])]);
$visibility = ($page==$last_page || $last_page<=0)? "hidden": "visible";
echo("<a class='pageLink pageLinkPrev' style='visibility: $visibility' href='?$query'></a>\n");

# next page button
$query = query(["page"=>max([0, $page-1])]);
$visibility = ($page==0 || $last_page<=0)? "hidden": "visible";
echo("<a class='pageLink pageLinkNext' style='visibility: $visibility' href='?$query'></a>\n");

echo "<br />";

# pages
$labels = implode(",", $ENABLED_LABELS);
$fold_pages = max(2, (int) get($FOLD_PAGES, 10)); # how many buttons before folding into ranges
$size = 1; # how many pages a single button covers
while (($last_page+1)/$size > $fold_pages) $size *= $fold_pages;
if ($last_page>0) echo(page_links_html(0, $last_page, $size, $page, $fold_pages));



echo("</footer>\n");
#------------------------------------------

###############################################################################
###############################################################################
###############################################################################

function list_dir($dir) {
    /** Returns list of files from a $dir. */
    $list = array();
    if ($handle = opendir($dir)) {
        while (false !== ($entry = readdir($handle))) {
            if ($entry == "." || $entry == "..") continue;
            $path = $dir."/".$entry;
            $path = str_replace("//", "/", $path);
            $list[] = $path;
        }
        closedir($handle);
    }
    return $list;
};


function parse_entries($files, $enrichers) {
    /** Returns list of entries parsed from a list of files. 
     * Entries are arrays consisting of path, url, title and whatever is added by enrichers.
    */
    $entries = array();
    foreach($files as $entry) {
        # create basic entry with title, path and url
        $entry = array("title"=>basename($entry), "path"=>$entry);
        $entry["url"] = str_replace("%2F", "/", rawurlencode($entry["path"]));
        
        foreach ($enrichers as $field_name => $enricher) {
            $entry[$field_name] = $enricher($entry);   
        }
        $entries[] = $entry;
    }
    return $entries;
};


function paging($entries, $per_page, $page) {
    /** Returns range of entry indices matching the requested page. */
    $last_page = floor(count($entries) / $per_page) - 1;
    if (is_null($page)) $page = $last_page;

    $start = $page*$per_page;
    $end = $page*$per_page + $per_page; # not included
    if ($page==$last_page) $end = count($entries); # the home page goes until the end

    $page = max([min([$page, $last_page]), 0]);
    return [$page, $start, $end, $last_page];
};


function page_links_html($from, $to, $size, $page, $fold_pages) {
    /** Returns links to the pages $from..$to (the newest first). Every $size consecutive pages are
     * folded into a single range button (e.g. 0-9) which unfold() in actions.js replaces with the
     * $fold_pages parts it holds. A range holding the current page is printed as its parts. */
    $html = "";
    for ($f=$from; $f<=$to; $f+=$size) {
        $t = min($f+$size-1, $to);
        $parts = ceil(($t-$f+1)/($size/$fold_pages)); # how many buttons the range would unfold into
        if ($size<=1) { # a single page
            $query = query(["page"=>$f]);
            $links = "<a class='pageLink ".($f==$page?"pageLinkEnabled":"pageLinkDisabled")."' href='?$query'>$f</a>\n";
        } else if (($page>=$f && $page<=$t) || $parts<$fold_pages) { # never fold the current page
            $links = page_links_html($f, $t, $size/$fold_pages, $page, $fold_pages); # nor too few parts
        } else { # fold the range into a single button hiding the parts until it is clicked
            $links = "<span class='pageFold'>".
                     "<a class='pageLink pageLinkDisabled pageLinkRange' onclick='unfold(this)'>$f-$t</a>".
                     "<span class='pageFoldContent'>".page_links_html($f, $t, $size/$fold_pages, $page, $fold_pages)."</span>".
                     "</span>\n";
        }
        $html = $links.$html; # pages are listed in the reversed order
    }
    return $html;
};


###############################################################################
###############################################################################
###############################################################################
# Parsers and enrichers creating new entry fields out of existing ones:


function parse_labels($entry) {
    /** Returns labels extracted from $entry["title"] (in format: [label]). */
    global $EMPTY_LABEL;
    preg_match_all('/\[.*?\]/', $entry["title"], $matches);
    $labels = $matches[0];
    foreach ($labels as &$label) {
        $label = str_replace("[", "", $label);
        $label = str_replace("]", "", $label);
        //$label = str_replace(" ", "_", $label);
    }
    if (count($labels)<=0) { # no labels
        $labels = array($EMPTY_LABEL);
    }
    return $labels;
}


function parse_date(&$entry) {
    /** Returns date extracted from $entry["title"]  (in format: yyyy-mm-dd). */        
    preg_match('/\d\d\d\d-\d\d-\d\d/', $entry["title"], $date);
    $entry["title"] = str_replace($date[0], "", $entry["title"]);
    return strtotime($date[0]);
}


function retrieve_mtime($entry) {
    return filemtime($entry["path"]);
}


function timestamp_html1($entry) {
    if ($entry["timestamp"]=="") return "";
    return date('Y-m-d', $entry["timestamp"]);
}


function timestamp_html2($entry) {
    if ($entry["timestamp"]=="") return "";
    return date('F d Y h:i A', $entry["timestamp"]);
}


function format_title_html($entry) {
    /** Returns parsed and formatted $entry["title"]. */
    global $TITLE_REPLACE;
    $entry_title = $entry["title"];            
    foreach ($TITLE_REPLACE as $key => $value) {
        $entry_title = str_replace($key, $value, $entry_title);
    }
    foreach ($entry["labels"] as $key => $match) {
        $entry_title = str_replace("[".$match."]", "", $entry_title);            
    }
    $entry_title = trim($entry_title);
    return $entry_title;
}


function retrieve_icon_html($entry) {
    /** Returns icon_html if available for an entry. */  
    if (file_exists($entry["path"]."/icon.png")) {                   
        return "<img src='".$entry["url"]."/icon.png' class='entryIcon' alt='' />\n";
    }
    return "";
}


function retrieve_abstract_html($entry) {
    /** Returns abstract_html if available for an entry. */
    global $ABSTRACT_READ_MORE_TEXT;
    global $ABSTRACT_HREF;
    global $ABSTRACT_WORDS;
    $abstract = $entry["path"]."/abstract.html";
    $md = is_dir($entry["path"])? $entry["path"]."/main.md": $entry["path"];
    $abstract_text = null;
    if (file_exists($abstract)) {
        $abstract_text = file_get_contents($abstract);
    } else if (get($ABSTRACT_WORDS, 0)>0 && substr($md, -3)==".md" && file_exists($md)) {
        $abstract_text = md_abstract($md, $ABSTRACT_WORDS);
    }
    if (is_null($abstract_text)) return "";
    return "$abstract_text\n <a href='".format_fields($ABSTRACT_HREF, $entry)."' class='readmoreLink'>$ABSTRACT_READ_MORE_TEXT</a> <br />\n";
}


function md_abstract($path, $words) {
    /** Returns the first $words words of the first text paragraph of an MD file (null if none). */
    require_once 'parsedown.php';
    $md = file_get_contents($path, false, null, 0, 5000); # the beginning is enough
    preg_match_all('/<p>(.*?)<\/p>/s', (new Parsedown())->text($md), $paragraphs);
    foreach ($paragraphs[1] as $text) {
        $text = trim(strip_tags($text));
        if ($text=="") continue; # e.g. only an image
        $all = preg_split('/\s+/', $text);
        return implode(" ", array_slice($all, 0, $words)).(count($all)>$words? "…": "");
    }
    return null;
}


function format_labels_html($entry) {
    /** Returns $entry["labels"] formatted to html. */
    $labels_html = "";
    foreach ($entry["labels"] as $label) {   
        $color = string2color($label);                   
        $query = query(["labels"=>$label], ["page"]);
        $labels_html = $labels_html."<a class='label entryLabel' style='color: $color; border-color: $color;' href='?$query'>$label</a>\n";
    }
    return $labels_html;
}


###############################################################################
###############################################################################
###############################################################################
# Labels nav panel:


function extract_label2count($entries) {
    $labels = array();
    foreach($entries as $entry) {
        foreach ($entry["labels"] as $label) $labels[$label] += 1;
    }
    return $labels;
}


function label_nav_html($label, &$enabled_labels) {
    global $LABEL_DISABLED_COLOR;
    $color = string2color($label);       
    $hover_events = " onmouseover=\"this.style.color='@oncolor';\"  onmouseout=\"this.style.color='@offcolor';\" ";
    $enabled = array_combine($enabled_labels, $enabled_labels); # make copy and move values to keys

    if (in_array($label, $enabled_labels)) { # disabling a label
        unset($enabled[$label]);
        $query = query(["labels"=>implode(",", $enabled)], ["page", "display"]);
        $hover_events = strtr($hover_events, ["@oncolor"=>$LABEL_DISABLED_COLOR, "@offcolor"=>$color]);
        $html = "<a class='label labelNav' style='color: $color; border-color: $color;' href='?$query' $hover_events>$label</a> \n";
    } else { # enabling a label
        $enabled[] = $label;
        $query = query(["labels"=>implode(",", $enabled)], ["page", "display"]);
        $hover_events = strtr($hover_events, ["@oncolor"=>$color, "@offcolor"=>$LABEL_DISABLED_COLOR]);
        $html = "<a class='label labelNav' href='?$query' $hover_events>$label</a> \n";
    }
    return $html;
}


###############################################################################
###############################################################################
###############################################################################
# Auxiliary:


function format_fields($format, $fields) {
    # add prefix @ to each field
    $mapping = array();
    foreach ($fields as $field_key => $field_value) $mapping['@'.$field_key]=$field_value; 
    return strtr($format, $mapping);
}


function get(&$var, $default=null) {
    return isset($var)? $var: $default;
}


function string2color($str) {
    /** Returns color for string. */
    #$code = dechex(crc32($str));
    #$code = "#".substr($code, 0, 6);
    global $LABEL_COLORS;
    // crc32() is negative for half of all strings on 32-bit PHP; use its unsigned value
    $ix = (int) fmod((float) sprintf('%u', crc32($str)), count($LABEL_COLORS));
    return $LABEL_COLORS[$ix];
}


function query($set=[], $drop=[]) {
    /** Returns GET query with certain entries set or dropped.
     * The result is url-encoded and html-escaped, i.e. ready to be put
     * inside a (quoted) href attribute. */
    $query = implode_kv(drop_keys(array_merge($_GET, $set), $drop));
    return htmlspecialchars($query, ENT_QUOTES, 'UTF-8');
}


function implode_kv($arr, $sep="&", $sepv="=") {
    /** Glues array entries (keys and values are url-encoded). */
    $str = "";
    foreach ($arr as $key => $val) {
        if (is_array($val)) continue; # skip array-valued params, e.g. ?labels[]=x
        $str .= $sep.rawurlencode((string)$key).$sepv.rawurlencode((string)$val);
    };
    return substr($str, strlen($sep));
}


function drop_keys($arr, $keys=[]) {
    /** Returns a copy of array with keys removed. */
    foreach ($keys as $k) {
        unset($arr[$k]);
    }
    return $arr;
}


?> 

</body>
</html>



