<?php
function input_field(string $name,string $label,mixed $value='',string $type='text',bool $required=false,int $max=255): void {
 echo '<div class="mb-3"><label class="form-label" for="'.e($name).'">'.e($label).'</label><input id="'.e($name).'" name="'.e($name).'" type="'.e($type).'" class="form-control" value="'.e($value).'" maxlength="'.$max.'"'.($required?' required':'').($type==='number'?' step="any"':'').'></div>';
}
function select_field(string $name,string $label,array $options,mixed $selected=null): void {
 echo '<div class="mb-3"><label class="form-label" for="'.e($name).'">'.e($label).'</label><select class="form-select" name="'.e($name).'" id="'.e($name).'">';
 foreach($options as $value=>$text) echo '<option value="'.e($value).'"'.((string)$selected===(string)$value?' selected':'').'>'.e($text).'</option>';
 echo '</select></div>';
}
