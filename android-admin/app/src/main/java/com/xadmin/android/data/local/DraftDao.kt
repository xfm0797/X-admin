package com.xadmin.android.data.local

import androidx.room.Dao
import androidx.room.Delete
import androidx.room.Insert
import androidx.room.OnConflictStrategy
import androidx.room.Query
import androidx.room.Update
import kotlinx.coroutines.flow.Flow

@Dao
interface DraftDao {

    @Query("SELECT * FROM drafts ORDER BY updatedAt DESC")
    fun observeAll(): Flow<List<DraftEntity>>

    @Query("SELECT * FROM drafts WHERE localId = :localId")
    suspend fun get(localId: Long): DraftEntity?

    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun insert(entity: DraftEntity): Long

    @Update
    suspend fun update(entity: DraftEntity)

    @Delete
    suspend fun delete(entity: DraftEntity)

    @Query("DELETE FROM drafts WHERE localId = :localId")
    suspend fun deleteById(localId: Long)
}
