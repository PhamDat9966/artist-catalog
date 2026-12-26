<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Requests\ArtistRequest as MainRequest;
use App\Http\Controllers\Admin\AdminController;
use App\Models\ArtistModel as MainModel;
use App\Models\GenresModel;

class ArtistController extends AdminController
{
    public function __construct()
    {
        $this->controllerName       = 'artist';
        $this->model  = new MainModel();
        parent::__construct();
    }
    public function index(Request $request)
    {
        $this->params['filter']['status']   = $request->input('filter_status','all'); // $request->input() là do laravel định nghĩa, tương đương với $_GET
        $this->params['search']['field']    = $request->input('search_field','');
        $this->params['search']['value']    = $request->input('search_value','');

        //Params date
        $this->params['filter']['created']   = $request->input('filter_created');
        $this->params['filter']['modified']  = $request->input('filter_modified');
        $this->params['filter']['date']      = $request->input('filter_date');

        //pagination:
        $this->params['offset']              = $request->input('offset',0);
        $this->params['limit']               = $request->input('limit',4);

        // dd($request->all());

        // $artists = DB::table('artist')
        //             ->where('status', 'active')
        //             ->orderByDesc('id')
        //             ->paginate(10);

        $artists                = $this->model->listItemsAPI($this->params,['task' => "admin-list-items"]);
        // dd($artists->toArray());
        $artistsStatusCount     = $this->model->countItems($this->params,['task' => "admin-count-items-group-by-status"]);

        return response()->json([
            'artists'           => $artists,
            'status_count'      => $artistsStatusCount,
            'controllerName'    => $this->controllerName
        ]);
    }

    public function show($id)
    {
        $this->params['id'] = $id;
        $artist             = $this->model->getItem($this->params,['task' => "get-item-active"]);

        /*
            Đùng lệnh dd ở backend để gây lỗi chủ động, để frondend hiện url của backend->chạy url đó để trực tiếp
            debug API controller của backend
         */
        // dd($artist->toArray());

        if (!$artist) {
            return response()->json(['message' => 'Không tìm thấy ca sĩ'], 404);
        }

        $albums = DB::table('album')
                    ->where('artist_id', $artist->id)
                    ->where('status', 'active')
                    ->orderByDesc('id')
                    ->get()
                    ->map(fn ($a) => [
                        'id'    => $a->id,
                        'name'  => $a->name,
                        'thumb' => $a->thumb ? asset('images/album/' . $a->thumb) : null,
                    ]);

        return response()->json([
            'data' => [
                'id'                => $artist->id,
                'name'              => $artist->name,
                'thumb'             => $artist->thumb ? asset('images/artist/' . $artist->thumb) : null,
                'genres'            => $artist->genres,
                'albums'            => $albums,
                'controllerName'    => $this->controllerName
            ],
        ]);
    }

    public function status(Request $request)
    {
        // dd("status");
        // Xóa sạch các cache liên quan đến controller này khi có thay đổi dữ liệu
        $this->clearCache();

        $params['currentStatus']    = $request->status;
        $params['id']               = $request->id;

        // dd("params:",$params);

        $status = $request->status == 'active' ? 'inactive' : 'active';

        $returnModified                 = $this->model->saveItem($params,['task' => 'change-status']);

        $userIcon   = config('zvn.template.font_awesome.user');
        $clockIcon  = config('zvn.template.font_awesome.clock');

        $returnModified['modified_by']  = $userIcon.' '.$returnModified['modified_by'];
        $returnModified['modified']     = $clockIcon.' '.$returnModified['modified'];

        //Class của bootstrap và class khi status thay đổi trạng thái sẽ được quyết định tại đây
        $infomationStatus           =   config('zvn.template.status')[$status];
        $infomationStatus['class']  =   'btn btn-round status-ajax '. $infomationStatus['class'];

        $link = route($this->controllerName . '/status',['status'=>$status, 'id'=>$request->id]);

        return response()->json([
            'status'            =>  $status,
            'statusInfo'        =>  $infomationStatus,
            'link'              =>  $link,
            'modified'          =>  $returnModified['modified'],
            'modified_by'       =>  $returnModified['modified_by'],
            'controllerName'    => $this->controllerName
        ]);

    }

    public function delete(Request $request)
    {
        // Xóa sạch các cache liên quan đến controller này khi có thay đổi dữ liệu
       $this->clearCache();
        $params['id']               = $request->id;
        $this->model->deleteItem($params,['task' => 'delete-item']);
        // return redirect()->route($this->controllerName)->with('zvn_notily','Phần tử ID = ' .$params['id'] .' đã được xóa!');
        return response()->json([
            'zvn_notily'        =>  'Phần tử ID = ' .$params['id'] .' đã được xóa!',
        ]);
    }

    public function form(Request $request)
    {
        $item   = null;

        $autoIncrement = $this->model->getItem(null,['task'=>'get-auto-increment']);
        $autoIncrement = $autoIncrement[0]->AUTO_INCREMENT;

        /* Genres: thể loại âm nhạc nghệ sĩ tham gia */
        $genreList = GenresModel::where('status', 'active')->pluck('name', 'id')->toArray();
        $selectedGenres = [];   //Danh sách các thể loại âm nhạc mà nghê sĩ tham gia

        if($request->id !== null){
            $this->params['id']   = $request->id;
            $autoIncrement        = $this->params['id'];
            $item = $this->model->getItem($this->params,['task'=>'get-item']);

            if (!empty($item['id'])) {
                $selectedGenres = $item->genres()->pluck('genres.id')->toArray();
            }

        }

        $nodes = $this->model->listItems($this->params, ['task'=>'admin-list-items-in-select-box']);

        return response()->json([
            'item'              =>$item,
            'autoIncrement'     =>$autoIncrement,
            'nodes'             =>$nodes,
            'genreList'         =>$genreList,
            'selectedGenres'    =>$selectedGenres,
            'controllerName'    =>$this->controllerName
        ]);
    }

    public function save(MainRequest $request) // MainRequest là đối tượng $request có validate
    {
        // return response()->json([
        //     'params'=> $request->all(),
        //     'input' => $request->except('thumb'),
        //     'file'  => $request->file('thumb')?->getClientOriginalName(),
        // ]);

        if($request->method() == 'POST'){

            $params = $request->all();  // Lấy param từ request
            // dd($params);
            $task   = 'add-item';
            $notify = 'Thêm phần tử thành công!';

            if($params['id'] !== null){
                $task = 'edit-item';
                $notify   = 'Cập nhật thành công!';
            }

            $this->model->saveItem($params,['task'=>$task]);
            return response()->json([
                'zvn_notily'        => $notify
            ]);
        }
    }
}
